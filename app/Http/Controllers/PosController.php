<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Prescription;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockAdjustment;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->input('search');
        $categoryId = $request->input('category_id');

        $medicines = Medicine::with(['category:id,name', 'medicineUnits'])
            ->where('stock', '>', 0)
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('generic_name', 'like', "%{$search}%");
                });
            })
            ->when($categoryId, function ($q, $categoryId) {
                $q->where('category_id', $categoryId);
            })
            ->orderBy('name')
            ->get()
            ->map(function (Medicine $med) {
                $med->setAttribute('available_units', $med->resolveAvailableUnits());
                return $med;
            });

        $categories = Category::select('id', 'name')->orderBy('name')->get();

        // Recent sales by current user for fast access
        $recentSales = Sale::where('user_id', $request->user()->id)
            ->whereDate('created_at', Carbon::today())
            ->with('items')
            ->latest()
            ->take(5)
            ->get();

        // Ready prescriptions waiting to be redeemed at POS
        $readyPrescriptions = Prescription::with(['items.ingredients.medicine'])
            ->whereIn('status', ['pending', 'processed'])
            ->orderBy('id', 'desc')
            ->get();

        return Inertia::render('Pos/Index', [
            'medicines' => $medicines,
            'categories' => $categories,
            'recentSales' => $recentSales,
            'readyPrescriptions' => $readyPrescriptions,
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', 'string', 'in:cash,qris,transfer'],
            'cash_paid' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'prescription_id' => ['nullable', 'exists:prescriptions,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_name' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $request->user();
        $discount = (float) ($validated['discount'] ?? 0);
        $cashPaid = (float) $validated['cash_paid'];
        $customerName = !empty($validated['customer_name']) ? trim($validated['customer_name']) : 'Pelanggan Umum';

        try {
            $sale = DB::transaction(function () use ($validated, $user, $discount, $cashPaid, $customerName) {
                $subtotal = 0;
                $processedItems = [];
                $cumulativeBaseNeeded = [];

                // 1. Validate each item and check stock with lock (including cumulative multi-unit lines of the same medicine)
                foreach ($validated['items'] as $item) {
                    $medicine = Medicine::with('medicineUnits')->where('id', $item['medicine_id'])->lockForUpdate()->first();

                    if (!$medicine) {
                        throw new Exception("Obat dengan ID {$item['medicine_id']} tidak ditemukan.");
                    }

                    // Resolve chosen packaging unit (Tab, Strip, Box, or default base unit)
                    $availableUnits = $medicine->resolveAvailableUnits();
                    $chosenUnit = $availableUnits[0];
                    if (!empty($item['unit_name'])) {
                        foreach ($availableUnits as $u) {
                            if (mb_strtolower($u['unit_name']) === mb_strtolower(trim($item['unit_name']))) {
                                $chosenUnit = $u;
                                break;
                            }
                        }
                    }

                    $unitQty = (int) $item['quantity'];
                    $convQty = max(1, (int) $chosenUnit['conversion_quantity']);
                    $baseQtyNeeded = $unitQty * $convQty;
                    $cumulativeBaseNeeded[$medicine->id] = ($cumulativeBaseNeeded[$medicine->id] ?? 0) + $baseQtyNeeded;
                    $totalRequestedForMed = $cumulativeBaseNeeded[$medicine->id];

                    $unitSellPrice = (float) $chosenUnit['sell_price'];
                    $effectiveBasePrice = $convQty > 1 ? round($unitSellPrice / $convQty, 2) : $unitSellPrice;

                    // Ensure legacy unbatched stock has a batch row
                    if ($medicine->batches()->count() === 0 && $medicine->stock > 0) {
                        MedicineBatch::create([
                            'medicine_id' => $medicine->id,
                            'batch_number' => 'LOT-INIT-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $medicine->code), 0, 4)),
                            'expiry_date' => $medicine->expiry_date ?: Carbon::now()->addYear()->format('Y-m-d'),
                            'initial_stock' => $medicine->stock,
                            'current_stock' => $medicine->stock,
                            'buy_price' => $medicine->buy_price,
                            'notes' => 'Batch inisialisasi otomatis kasir',
                        ]);
                    }

                    // Verify saleable (non-expired) stock against cumulative base quantity needed across all cart lines
                    $saleableStock = (int) $medicine->saleableBatches()->sum('current_stock');
                    if ($saleableStock < $totalRequestedForMed) {
                        $expiredCount = (int) $medicine->expiredBatches()->sum('current_stock');
                        if ($expiredCount > 0) {
                            throw new Exception("Stok layak jual untuk '{$medicine->name}' tidak mencukupi (stok layak jual: {$saleableStock} {$medicine->unit}, terdapat {$expiredCount} {$medicine->unit} kadaluarsa).");
                        }
                        throw new Exception("Stok untuk {$medicine->name} tidak mencukupi (sisa: {$medicine->stock} {$medicine->unit}, total diminta: {$totalRequestedForMed} {$medicine->unit}).");
                    }

                    $itemSubtotal = $unitSellPrice * $unitQty;
                    $subtotal += $itemSubtotal;

                    $processedItems[] = [
                        'medicine' => $medicine,
                        'quantity' => $baseQtyNeeded,
                        'unit_qty' => $unitQty,
                        'unit_name' => $chosenUnit['unit_name'],
                        'conv_qty' => $convQty,
                        'unit_sell_price' => $unitSellPrice,
                        'price' => $effectiveBasePrice,
                        'subtotal' => $itemSubtotal,
                    ];
                }

                $totalAmount = max(0, $subtotal - $discount);

                if ($validated['payment_method'] === 'cash' && $cashPaid < $totalAmount) {
                    throw new Exception("Nominal pembayaran tunai (Rp " . number_format($cashPaid, 0, ',', '.') . ") kurang dari total belanja (Rp " . number_format($totalAmount, 0, ',', '.') . ").");
                }

                $changeAmount = $validated['payment_method'] === 'cash' ? max(0, $cashPaid - $totalAmount) : 0;

                // 2. Generate unique invoice number: INV-YYYYMMDD-XXXX
                $datePrefix = Carbon::now()->format('Ymd');
                $lastSaleToday = Sale::where('invoice_number', 'like', "INV-{$datePrefix}-%")
                    ->orderBy('id', 'desc')
                    ->first();

                if ($lastSaleToday) {
                    $lastSeq = (int) substr($lastSaleToday->invoice_number, -4);
                    $seq = str_pad($lastSeq + 1, 4, '0', STR_PAD_LEFT);
                } else {
                    $seq = '0001';
                }

                $invoiceNumber = "INV-{$datePrefix}-{$seq}";

                $prescription = null;
                if (!empty($validated['prescription_id'])) {
                    $prescription = Prescription::findOrFail($validated['prescription_id']);
                    if ($prescription->status === 'completed') {
                        throw new Exception("Resep dokter {$prescription->prescription_number} sudah pernah ditebus.");
                    }
                }

                // 3. Create Sale record
                $sale = Sale::create([
                    'invoice_number' => $invoiceNumber,
                    'user_id' => $user->id,
                    'customer_name' => $customerName,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'total_amount' => $totalAmount,
                    'payment_method' => $validated['payment_method'],
                    'cash_paid' => $validated['payment_method'] === 'cash' ? $cashPaid : $totalAmount,
                    'change_amount' => $changeAmount,
                    'notes' => $validated['notes'] ?? null,
                    'prescription_id' => $prescription?->id,
                ]);

                // 4. Create SaleItems and update stock via FEFO (First Expired, First Out)
                foreach ($processedItems as $pItem) {
                    /** @var Medicine $med */
                    $med = $pItem['medicine'];
                    $totalBaseQty = (int) $pItem['quantity'];
                    $neededQty = $totalBaseQty;
                    $convQty = max(1, (int) $pItem['conv_qty']);
                    $soldUnitName = $pItem['unit_name'];
                    $soldUnitPrice = (float) $pItem['unit_sell_price'];
                    $remainingSubtotal = (float) $pItem['subtotal'];
                    $oldStock = $med->stock;

                    // Ensure legacy unbatched stock has a batch row before FEFO deduction
                    if ($med->batches()->count() === 0 && $med->stock > 0) {
                        MedicineBatch::create([
                            'medicine_id' => $med->id,
                            'batch_number' => 'LOT-INIT-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $med->code), 0, 4)),
                            'expiry_date' => $med->expiry_date ?: Carbon::now()->addYear()->format('Y-m-d'),
                            'initial_stock' => $med->stock,
                            'current_stock' => $med->stock,
                            'buy_price' => $med->buy_price,
                            'notes' => 'Batch inisialisasi otomatis kasir',
                        ]);
                    }

                    // Fetch saleable (non-expired) batches sorted by earliest expiry date (FEFO)
                    $batches = $med->saleableBatches()->lockForUpdate()->get();

                    if ($batches->isNotEmpty()) {
                        foreach ($batches as $batch) {
                            if ($neededQty <= 0) break;
                            $deduct = min($batch->current_stock, $neededQty);
                            $batch->decrement('current_stock', $deduct);
                            $neededQty -= $deduct;

                            $sliceUnitQty = round($deduct / $convQty, 2);
                            $sliceSubtotal = $neededQty <= 0
                                ? $remainingSubtotal
                                : round(($deduct / $totalBaseQty) * $pItem['subtotal'], 2);
                            $remainingSubtotal = max(0, $remainingSubtotal - $sliceSubtotal);

                            SaleItem::create([
                                'sale_id' => $sale->id,
                                'medicine_id' => $med->id,
                                'batch_id' => $batch->id,
                                'batch_number' => $batch->batch_number,
                                'medicine_name' => $med->name,
                                'medicine_code' => $med->code,
                                'unit' => $soldUnitName,
                                'sold_unit' => $soldUnitName,
                                'sold_quantity' => $sliceUnitQty,
                                'sold_unit_price' => $soldUnitPrice,
                                'conversion_quantity' => $convQty,
                                'price' => $pItem['price'],
                                'quantity' => $deduct,
                                'subtotal' => $sliceSubtotal,
                            ]);

                            StockAdjustment::create([
                                'medicine_id' => $med->id,
                                'batch_id' => $batch->id,
                                'batch_number' => $batch->batch_number,
                                'user_id' => $user->id,
                                'type' => 'out',
                                'quantity' => $deduct,
                                'unit_used' => $soldUnitName,
                                'unit_quantity' => $sliceUnitQty,
                                'conversion_quantity' => $convQty,
                                'stock_before' => $batch->current_stock + $deduct,
                                'stock_after' => $batch->current_stock,
                                'notes' => "Penjualan #{$invoiceNumber}" . ($convQty > 1 ? " ({$sliceUnitQty} {$soldUnitName})" : '') . " (Batch: {$batch->batch_number})",
                                'source_type' => 'sale',
                                'source_id' => $sale->id,
                            ]);
                        }

                        // If any remaining quantity wasn't covered by active batches
                        if ($neededQty > 0) {
                            $sliceUnitQty = round($neededQty / $convQty, 2);
                            SaleItem::create([
                                'sale_id' => $sale->id,
                                'medicine_id' => $med->id,
                                'medicine_name' => $med->name,
                                'medicine_code' => $med->code,
                                'unit' => $soldUnitName,
                                'sold_unit' => $soldUnitName,
                                'sold_quantity' => $sliceUnitQty,
                                'sold_unit_price' => $soldUnitPrice,
                                'conversion_quantity' => $convQty,
                                'price' => $pItem['price'],
                                'quantity' => $neededQty,
                                'subtotal' => $remainingSubtotal,
                            ]);

                            StockAdjustment::create([
                                'medicine_id' => $med->id,
                                'user_id' => $user->id,
                                'type' => 'out',
                                'quantity' => $neededQty,
                                'unit_used' => $soldUnitName,
                                'unit_quantity' => $sliceUnitQty,
                                'conversion_quantity' => $convQty,
                                'stock_before' => $oldStock,
                                'stock_after' => max(0, $oldStock - $neededQty),
                                'notes' => "Penjualan #{$invoiceNumber}" . ($convQty > 1 ? " ({$sliceUnitQty} {$soldUnitName})" : ''),
                                'source_type' => 'sale',
                                'source_id' => $sale->id,
                            ]);
                        }

                        $med->syncStockFromBatches();
                    } else {
                        // Fallback if medicine has no batch records
                        SaleItem::create([
                            'sale_id' => $sale->id,
                            'medicine_id' => $med->id,
                            'medicine_name' => $med->name,
                            'medicine_code' => $med->code,
                            'unit' => $soldUnitName,
                            'sold_unit' => $soldUnitName,
                            'sold_quantity' => $pItem['unit_qty'],
                            'sold_unit_price' => $soldUnitPrice,
                            'conversion_quantity' => $convQty,
                            'price' => $pItem['price'],
                            'quantity' => $neededQty,
                            'subtotal' => $pItem['subtotal'],
                        ]);

                        $newStock = max(0, $oldStock - $neededQty);
                        $med->update(['stock' => $newStock]);

                        StockAdjustment::create([
                            'medicine_id' => $med->id,
                            'user_id' => $user->id,
                            'type' => 'out',
                            'quantity' => $neededQty,
                            'unit_used' => $soldUnitName,
                            'unit_quantity' => $pItem['unit_qty'],
                            'conversion_quantity' => $convQty,
                            'stock_before' => $oldStock,
                            'stock_after' => $newStock,
                            'notes' => "Penjualan #{$invoiceNumber}" . ($convQty > 1 ? " ({$pItem['unit_qty']} {$soldUnitName})" : ''),
                            'source_type' => 'sale',
                            'source_id' => $sale->id,
                        ]);
                    }
                }

                if ($prescription) {
                    $prescription->update([
                        'status' => 'completed',
                        'sale_id' => $sale->id,
                        'processed_by' => $user->id,
                    ]);
                }

                return $sale->load(['items', 'user:id,name', 'prescription']);
            });

            return redirect()->route('pos.index')
                ->with('success', "Transaksi berhasil disimpan! Nomor Faktur: {$sale->invoice_number}")
                ->with('completed_sale', $sale);
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function history(Request $request): Response
    {
        $search = $request->input('search');
        $date = $request->input('date');

        $query = Sale::with(['user:id,name', 'items', 'prescription:id,prescription_number,doctor_name,patient_name'])
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%");
                });
            })
            ->when($date, function ($q, $date) {
                $q->whereDate('created_at', $date);
            });

        // Kasir only sees their own transactions unless Admin
        if ($request->user()->isKasir()) {
            $query->where('user_id', $request->user()->id);
        }

        $sales = $query->latest()->paginate(15)->withQueryString();

        return Inertia::render('Pos/History', [
            'sales' => $sales,
            'filters' => [
                'search' => $search,
                'date' => $date,
            ],
        ]);
    }

    public function show(Sale $sale): Response
    {
        $sale->load([
            'items',
            'user:id,name',
            'prescription:id,prescription_number,doctor_name,doctor_sip,patient_name,patient_age,type,service_fee',
        ]);

        return Inertia::render('Pos/Receipt', [
            'sale' => $sale,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\FinancialTransaction;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\PharmacyProfile;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseReceiving;
use App\Models\PurchaseReceivingItem;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->input('tab', 'orders'); // 'orders' (Tahap 1: SP) or 'receivings' (Tahap 2: Obat Masuk)
        $spType = $request->input('sp_type', 'all'); // 'all', 'biasa', 'prekursor', 'oot'
        $supplierId = $request->input('supplier_id', '');
        $status = $request->input('status', 'all');
        $search = $request->input('search', '');

        // Tahap 1: Surat Pesanan Query
        $ordersQuery = PurchaseOrder::with([
            'supplier:id,code,name,phone,default_term_days',
            'creator:id,name',
            'items.medicine:id,code,name,unit,sp_category',
        ])
            ->when($spType !== 'all', fn ($q) => $q->where('sp_type', $spType))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('sp_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.medicine', fn ($mq) => $mq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('sp_date')
            ->latest('id');

        $orders = $ordersQuery->paginate(12, ['*'], 'orders_page')->withQueryString();

        // Tahap 2: Data Penerimaan Obat Masuk Query (Dipisahkan per SP: OOT, Prekursor, Biasa)
        $receivingsQuery = PurchaseReceiving::with([
            'purchaseOrder:id,sp_number,sp_date,sp_type',
            'supplier:id,code,name',
            'receiver:id,name',
            'items.medicine:id,code,name,unit,sp_category',
        ])
            ->when($spType !== 'all', fn ($q) => $q->where('sp_type', $spType))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('receiving_number', 'like', "%{$search}%")
                        ->orWhere('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('purchaseOrder', fn ($pq) => $pq->where('sp_number', 'like', "%{$search}%"))
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.medicine', fn ($mq) => $mq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('receiving_date')
            ->latest('id');

        $receivings = $receivingsQuery->paginate(12, ['*'], 'receivings_page')->withQueryString();

        // Open SPs waiting to be received (Tahap 1 -> Tahap 2 bridge)
        $openOrders = PurchaseOrder::with([
            'supplier:id,code,name,default_term_days',
            'items.medicine.medicineUnits',
        ])
            ->whereIn('status', ['ordered', 'partial'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(function (PurchaseOrder $po) {
                $po->items->transform(function (PurchaseOrderItem $item) {
                    if ($item->medicine) {
                        $item->medicine->setAttribute('available_units', $item->medicine->resolveAvailableUnits());
                    }
                    return $item;
                });
                return $po;
            });

        $suppliers = Supplier::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'default_term_days']);

        $medicines = Medicine::with('medicineUnits')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'generic_name', 'unit', 'buy_price', 'sell_price', 'stock', 'sp_category'])
            ->map(function (Medicine $med) {
                $med->setAttribute('available_units', $med->resolveAvailableUnits());
                return $med;
            });

        $summary = [
            'orders_total' => PurchaseOrder::count(),
            'orders_pending' => PurchaseOrder::whereIn('status', ['ordered', 'partial'])->count(),
            'receivings_all' => PurchaseReceiving::count(),
            'receivings_biasa' => PurchaseReceiving::where('sp_type', 'biasa')->count(),
            'receivings_prekursor' => PurchaseReceiving::where('sp_type', 'prekursor')->count(),
            'receivings_oot' => PurchaseReceiving::where('sp_type', 'oot')->count(),
            'next_sp_numbers' => [
                'biasa' => PurchaseOrder::generateSpNumber('biasa'),
                'prekursor' => PurchaseOrder::generateSpNumber('prekursor'),
                'oot' => PurchaseOrder::generateSpNumber('oot'),
            ],
        ];

        return Inertia::render('Procurement/Index', [
            'orders' => $orders,
            'receivings' => $receivings,
            'openOrders' => $openOrders,
            'suppliers' => $suppliers,
            'medicines' => $medicines,
            'summary' => $summary,
            'filters' => [
                'tab' => $tab,
                'sp_type' => $spType,
                'supplier_id' => $supplierId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    /**
     * Tahap 1: Buat Dokumen Surat Pesanan (SP Biasa / Prekursor / OOT).
     */
    public function storeOrder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sp_type' => ['required', Rule::in(['biasa', 'prekursor', 'oot'])],
            'sp_number' => ['nullable', 'string', 'max:60', 'unique:purchase_orders,sp_number'],
            'sp_date' => ['required', 'date'],
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.unit_name' => ['required', 'string', 'max:50'],
            'items.*.quantity_ordered' => ['required', 'integer', 'min:1'],
            'items.*.estimated_buy_price' => ['required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'supplier_id.required' => 'Distributor / Supplier wajib dipilih.',
            'items.required' => 'Minimal harus ada 1 obat dalam Surat Pesanan.',
            'sp_number.unique' => 'Nomor Surat Pesanan tersebut sudah terdaftar.',
        ]);

        $spNumber = !empty($validated['sp_number'])
            ? trim($validated['sp_number'])
            : PurchaseOrder::generateSpNumber($validated['sp_type']);

        $order = DB::transaction(function () use ($validated, $spNumber, $request) {
            $po = PurchaseOrder::create([
                'sp_number' => $spNumber,
                'sp_date' => $validated['sp_date'],
                'sp_type' => $validated['sp_type'],
                'supplier_id' => $validated['supplier_id'],
                'status' => 'ordered',
                'estimated_total' => 0,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $estimatedTotal = 0;

            foreach ($validated['items'] as $itemData) {
                $medicine = Medicine::with('medicineUnits')->findOrFail($itemData['medicine_id']);
                $convQty = 1;
                $unitName = trim($itemData['unit_name']);

                foreach ($medicine->resolveAvailableUnits() as $u) {
                    if (mb_strtolower($u['unit_name']) === mb_strtolower($unitName)) {
                        $unitName = $u['unit_name'];
                        $convQty = max(1, (int) $u['conversion_quantity']);
                        break;
                    }
                }

                $qtyOrdered = (int) $itemData['quantity_ordered'];
                $estPrice = (float) $itemData['estimated_buy_price'];
                $lineSubtotal = $qtyOrdered * $estPrice;
                $estimatedTotal += $lineSubtotal;

                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'medicine_id' => $medicine->id,
                    'unit_name' => $unitName,
                    'conversion_quantity' => $convQty,
                    'quantity_ordered' => $qtyOrdered,
                    'quantity_received' => 0,
                    'estimated_buy_price' => $estPrice,
                    'subtotal' => $lineSubtotal,
                    'notes' => $itemData['notes'] ?? null,
                ]);
            }

            $po->update(['estimated_total' => $estimatedTotal]);

            return $po;
        });

        $typeLabel = PurchaseOrder::getSpTypeLabels()[$order->sp_type] ?? strtoupper($order->sp_type);

        return redirect()->route('procurement.index', ['tab' => 'orders', 'sp_type' => $order->sp_type])
            ->with('success', "{$typeLabel} #{$order->sp_number} berhasil dibuat. Silakan cetak SP atau lanjutkan Terima Barang saat pesanan tiba.");
    }

    /**
     * Cetak PDF Resmi Surat Pesanan (SP Biasa / Prekursor / OOT).
     */
    public function printOrderPdf(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'creator:id,name', 'items.medicine']);
        $pharmacy = PharmacyProfile::getSettings();
        $spTypeLabel = PurchaseOrder::getSpTypeLabels()[$purchaseOrder->sp_type] ?? 'Surat Pesanan Obat';

        $pdf = Pdf::loadView('reports.sp_pdf', [
            'pharmacy' => $pharmacy,
            'order' => $purchaseOrder,
            'spTypeLabel' => $spTypeLabel,
            'generatedAt' => Carbon::now()->translatedFormat('d F Y, H:i'),
        ])->setPaper('a4', 'portrait');

        $filename = 'surat-pesanan-' . strtolower($purchaseOrder->sp_number) . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Batalkan Surat Pesanan yang belum pernah diterima barangnya.
     */
    public function cancelOrder(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if ($purchaseOrder->receivings()->exists() || $purchaseOrder->status === 'received') {
            return redirect()->back()->with('error', 'Surat Pesanan yang sudah memiliki penerimaan barang tidak dapat dibatalkan.');
        }

        $purchaseOrder->update(['status' => 'cancelled']);

        return redirect()->back()->with('success', "Surat Pesanan #{$purchaseOrder->sp_number} berhasil dibatalkan.");
    }

    /**
     * Tahap 2: Terima Barang Masuk dari Distributor berdasarkan Surat Pesanan (SP).
     */
    public function storeReceiving(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'purchase_order_id' => ['required', 'exists:purchase_orders,id'],
            'invoice_number' => ['required', 'string', 'max:100'],
            'receiving_date' => ['required', 'date'],
            'payment_type' => ['required', Rule::in(['cash', 'credit'])],
            'payment_method' => ['nullable', Rule::in(['cash', 'transfer', 'qris'])],
            'due_date' => ['nullable', 'required_if:payment_type,credit', 'date'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['nullable', 'exists:purchase_order_items,id'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.unit_name' => ['required', 'string', 'max:50'],
            'items.*.quantity_received' => ['required', 'integer', 'min:1'],
            'items.*.buy_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.batch_number' => ['required', 'string', 'max:100'],
            'items.*.expiry_date' => ['required', 'date'],
        ], [
            'purchase_order_id.required' => 'Surat Pesanan (SP) wajib dipilih sebelum mencatat penerimaan obat.',
            'invoice_number.required' => 'Nomor Faktur dari distributor wajib diisi.',
            'due_date.required_if' => 'Tanggal jatuh tempo wajib diisi untuk pembelian kredit / hutang.',
            'items.required' => 'Minimal harus ada 1 item obat yang diterima.',
        ]);

        try {
            $receiving = DB::transaction(function () use ($validated, $request) {
                $po = PurchaseOrder::with(['supplier', 'items'])->lockForUpdate()->findOrFail($validated['purchase_order_id']);

                if ($po->status === 'cancelled') {
                    throw new Exception("Surat Pesanan #{$po->sp_number} sudah dibatalkan dan tidak dapat diproses penerimaannya.");
                }

                if ($po->status === 'received') {
                    throw new Exception("Surat Pesanan #{$po->sp_number} sudah selesai diterima seluruhnya.");
                }

                $cleanInvoice = trim($validated['invoice_number']);
                $duplicateInvoice = PurchaseReceiving::where('supplier_id', $po->supplier_id)
                    ->where('invoice_number', $cleanInvoice)
                    ->exists();
                if ($duplicateInvoice) {
                    throw new Exception("Nomor Faktur '{$cleanInvoice}' dari distributor {$po->supplier->name} sudah pernah dicatat sebelumnya.");
                }

                $receivingNumber = PurchaseReceiving::generateReceivingNumber();
                $paymentType = $validated['payment_type'];
                $paymentMethod = $validated['payment_method'] ?? 'transfer';
                $discountAmount = (float) ($validated['discount_amount'] ?? 0);
                $taxAmount = (float) ($validated['tax_amount'] ?? 0);

                $dueDate = $paymentType === 'credit'
                    ? ($validated['due_date'] ?? Carbon::parse($validated['receiving_date'])->addDays($po->supplier->default_term_days ?? 30)->format('Y-m-d'))
                    : null;

                $receiving = PurchaseReceiving::create([
                    'receiving_number' => $receivingNumber,
                    'purchase_order_id' => $po->id,
                    'supplier_id' => $po->supplier_id,
                    'sp_type' => $po->sp_type,
                    'invoice_number' => trim($validated['invoice_number']),
                    'receiving_date' => $validated['receiving_date'],
                    'payment_type' => $paymentType,
                    'payment_method' => $paymentMethod,
                    'due_date' => $dueDate,
                    'payment_status' => $paymentType === 'cash' ? 'paid' : 'unpaid',
                    'subtotal' => 0,
                    'discount_amount' => $discountAmount,
                    'tax_amount' => $taxAmount,
                    'grand_total' => 0,
                    'paid_amount' => 0,
                    'remaining_debt' => 0,
                    'notes' => $validated['notes'] ?? null,
                    'received_by' => $request->user()->id,
                ]);

                $subtotal = 0;

                foreach ($validated['items'] as $itemData) {
                    $medicine = Medicine::with('medicineUnits')->lockForUpdate()->findOrFail($itemData['medicine_id']);

                    // Ensure legacy unbatched stock has an initial batch before adding new batch
                    if ($medicine->stock > 0 && $medicine->batches()->count() === 0) {
                        MedicineBatch::create([
                            'medicine_id' => $medicine->id,
                            'batch_number' => 'LOT-INIT-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $medicine->code), 0, 4)),
                            'expiry_date' => $medicine->expiry_date ?: Carbon::now()->addYear()->format('Y-m-d'),
                            'initial_stock' => $medicine->stock,
                            'current_stock' => $medicine->stock,
                            'buy_price' => $medicine->buy_price,
                            'notes' => 'Batch inisialisasi stok awal',
                        ]);
                    }

                    $unitName = trim($itemData['unit_name']);
                    $convQty = 1;

                    // Match conversion factor from PO item first if linked, otherwise from medicine units
                    $poItem = null;
                    if (!empty($itemData['purchase_order_item_id'])) {
                        $poItem = PurchaseOrderItem::where('id', $itemData['purchase_order_item_id'])
                            ->where('purchase_order_id', $po->id)
                            ->first();
                    }

                    foreach ($medicine->resolveAvailableUnits() as $u) {
                        if (mb_strtolower($u['unit_name']) === mb_strtolower($unitName)) {
                            $unitName = $u['unit_name'];
                            $convQty = max(1, (int) $u['conversion_quantity']);
                            break;
                        }
                    }

                    if ($poItem && mb_strtolower($poItem->unit_name) === mb_strtolower($unitName) && $convQty === 1 && $poItem->conversion_quantity > 1) {
                        $convQty = (int) $poItem->conversion_quantity;
                    }

                    $qtyReceived = (int) $itemData['quantity_received'];
                    $baseQty = $qtyReceived * $convQty;
                    $buyPrice = (float) $itemData['buy_price'];
                    $discPct = (float) ($itemData['discount_percent'] ?? 0);
                    $netUnitBuyPrice = $buyPrice * (1 - ($discPct / 100));
                    $lineSubtotal = round($qtyReceived * $netUnitBuyPrice, 2);
                    $subtotal += $lineSubtotal;

                    $baseBuyPrice = $convQty > 1 ? round($netUnitBuyPrice / $convQty, 2) : round($netUnitBuyPrice, 2);
                    $batchNo = trim($itemData['batch_number']);
                    $stockBefore = $medicine->stock;

                    // Find matching batch or create a new batch
                    $batch = MedicineBatch::where('medicine_id', $medicine->id)
                        ->where('batch_number', $batchNo)
                        ->first();

                    if ($batch) {
                        $batch->update([
                            'initial_stock' => $batch->initial_stock + $baseQty,
                            'current_stock' => $batch->current_stock + $baseQty,
                            'expiry_date' => $itemData['expiry_date'],
                            'buy_price' => $baseBuyPrice > 0 ? $baseBuyPrice : $batch->buy_price,
                        ]);
                    } else {
                        $batch = MedicineBatch::create([
                            'medicine_id' => $medicine->id,
                            'batch_number' => $batchNo,
                            'expiry_date' => $itemData['expiry_date'],
                            'initial_stock' => $baseQty,
                            'current_stock' => $baseQty,
                            'buy_price' => $baseBuyPrice > 0 ? $baseBuyPrice : $medicine->buy_price,
                            'notes' => "Penerimaan SP #{$po->sp_number} / Faktur #{$receiving->invoice_number}",
                        ]);
                    }

                    // Update base buy_price on medicine if positive
                    if ($baseBuyPrice > 0) {
                        $medicine->update(['buy_price' => $baseBuyPrice]);
                        $medicine->medicineUnits()
                            ->where('unit_name', $unitName)
                            ->update(['buy_price' => round($netUnitBuyPrice, 2)]);
                        $medicine->medicineUnits()
                            ->where('conversion_quantity', 1)
                            ->update(['buy_price' => $baseBuyPrice]);
                    }

                    $medicine->syncStockFromBatches();

                    PurchaseReceivingItem::create([
                        'purchase_receiving_id' => $receiving->id,
                        'purchase_order_item_id' => $poItem?->id,
                        'medicine_id' => $medicine->id,
                        'batch_id' => $batch->id,
                        'batch_number' => $batch->batch_number,
                        'expiry_date' => $itemData['expiry_date'],
                        'unit_name' => $unitName,
                        'conversion_quantity' => $convQty,
                        'quantity_received' => $qtyReceived,
                        'base_quantity' => $baseQty,
                        'buy_price' => $buyPrice,
                        'discount_percent' => $discPct,
                        'subtotal' => $lineSubtotal,
                    ]);

                    StockAdjustment::create([
                        'medicine_id' => $medicine->id,
                        'batch_id' => $batch->id,
                        'batch_number' => $batch->batch_number,
                        'user_id' => $request->user()->id,
                        'type' => 'in',
                        'quantity' => $baseQty,
                        'unit_used' => $unitName,
                        'unit_quantity' => $qtyReceived,
                        'conversion_quantity' => $convQty,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockBefore + $baseQty,
                        'notes' => "Penerimaan SP #{$po->sp_number} ({$po->supplier->name}) - Faktur #{$receiving->invoice_number}",
                        'source_type' => 'receiving',
                        'source_id' => $receiving->id,
                    ]);

                    if ($poItem) {
                        if (mb_strtolower($poItem->unit_name) === mb_strtolower($unitName)) {
                            $incrementInOrderUnit = $qtyReceived;
                        } else {
                            $poConv = max(1, (int) $poItem->conversion_quantity);
                            $incrementInOrderUnit = intdiv($baseQty, $poConv);
                        }
                        if ($incrementInOrderUnit > 0) {
                            $poItem->increment('quantity_received', $incrementInOrderUnit);
                        }
                    }
                }

                $grandTotal = max(0, round($subtotal - $discountAmount + $taxAmount, 2));
                $paidAmount = $paymentType === 'cash' ? $grandTotal : 0;
                $remainingDebt = $paymentType === 'cash' ? 0 : $grandTotal;
                $finTrxId = null;

                // If paid directly in cash/transfer (Tunai Lunas), auto-record Expense in Keuangan & Arus Kas
                if ($paymentType === 'cash' && $grandTotal > 0) {
                    $finTrx = FinancialTransaction::create([
                        'transaction_number' => FinancialTransaction::generateTransactionNumber(),
                        'type' => 'expense',
                        'category' => 'pembelian_obat',
                        'amount' => $grandTotal,
                        'payment_method' => $paymentMethod,
                        'transaction_date' => $validated['receiving_date'],
                        'reference_number' => $receiving->invoice_number,
                        'description' => "Pembelian Tunai Obat PBF ({$po->supplier->name}) - Faktur #{$receiving->invoice_number} / SP #{$po->sp_number}",
                        'user_id' => $request->user()->id,
                    ]);
                    $finTrxId = $finTrx->id;
                }

                $receiving->update([
                    'subtotal' => $subtotal,
                    'grand_total' => $grandTotal,
                    'paid_amount' => $paidAmount,
                    'remaining_debt' => $remainingDebt,
                    'payment_status' => ($paymentType === 'cash' || $grandTotal <= 0) ? 'paid' : 'unpaid',
                    'financial_transaction_id' => $finTrxId,
                ]);

                $po->refreshReceiptStatus();

                return $receiving;
            });

            return redirect()->route('procurement.index', ['tab' => 'receivings', 'sp_type' => $receiving->sp_type])
                ->with('success', "Penerimaan obat #{$receiving->receiving_number} (Faktur #{$receiving->invoice_number}) berhasil disimpan dan stok batch telah diperbarui.");
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}

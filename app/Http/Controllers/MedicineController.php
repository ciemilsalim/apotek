<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineUnit;
use App\Models\PharmacyProfile;
use App\Models\StockAdjustment;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MedicineController extends Controller
{
    /**
     * Build the filtered medicine query shared by index and Excel export.
     */
    private function buildFilteredMedicineQuery(Request $request): array
    {
        $search = $request->input('search');
        $categoryId = $request->input('category_id');
        $spCategory = $request->input('sp_category');
        $status = $request->input('status'); // 'all', 'low_stock', 'out_of_stock', 'expiring'

        $query = Medicine::with(['category:id,name', 'batches', 'medicineUnits'])
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('generic_name', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhereHas('batches', function ($bq) use ($search) {
                            $bq->where('batch_number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('medicineUnits', function ($uq) use ($search) {
                            $uq->where('barcode', 'like', "%{$search}%");
                        });
                });
            })
            ->when($categoryId, function ($q, $categoryId) {
                $q->where('category_id', $categoryId);
            })
            ->when($spCategory, function ($q, $spCategory) {
                $q->where('sp_category', $spCategory);
            });

        if ($status === 'low_stock') {
            $query->whereColumn('stock', '<=', 'min_stock')->where('stock', '>', 0);
        } elseif ($status === 'out_of_stock') {
            $query->where('stock', '<=', 0);
        } elseif ($status === 'expiring') {
            $query->whereNotNull('expiry_date')
                ->where('expiry_date', '<=', Carbon::now()->addMonths(3));
        }

        return [$query, $search, $categoryId, $status];
    }

    public function index(Request $request): Response
    {
        [$query, $search, $categoryId, $status] = $this->buildFilteredMedicineQuery($request);

        $medicines = $query->latest()->paginate(10)->withQueryString();
        $medicines->getCollection()->transform(function (Medicine $med) {
            $med->setAttribute('available_units', $med->resolveAvailableUnits());
            return $med;
        });

        $categories = Category::select('id', 'name')->orderBy('name')->get();

        $defaultUnits = [
            'Tab',
            'Strip',
            'Box',
            'Botol',
            'Tablet',
            'Kaplet',
            'Kapsul',
            'Ampul',
            'Tube',
            'Pot',
            'Suppo',
            'Suspensi',
            'Sachet',
            'Vial',
            'Flash',
            'Pcs',
        ];

        $existingUnits = Medicine::query()
            ->whereNotNull('unit')
            ->where('unit', '!=', '')
            ->distinct()
            ->pluck('unit')
            ->all();

        $units = collect(array_merge($defaultUnits, $existingUnits))
            ->map(fn ($u) => trim((string) $u))
            ->filter()
            ->unique(fn ($u) => mb_strtolower($u))
            ->values()
            ->all();

        return Inertia::render('Medicines/Index', [
            'medicines' => $medicines,
            'categories' => $categories,
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId,
                'sp_category' => $request->input('sp_category', ''),
                'status' => $status ?? 'all',
            ],
            'units' => $units,
        ]);
    }

    /**
     * Sync multi-unit configurations (e.g., Tab, Strip, Box with per-unit buy & sell prices).
     */
    private function syncMedicineUnits(Medicine $medicine, $rawUnits): void
    {
        if ($rawUnits === null) {
            // If medicine already has configured units, keep base unit price/name aligned (scoped strictly to this medicine!)
            if ($medicine->medicineUnits()->exists()) {
                $medicine->medicineUnits()
                    ->where(function ($q) {
                        $q->where('is_base', true)
                            ->orWhere('conversion_quantity', 1);
                    })
                    ->update([
                        'unit_name' => $medicine->unit,
                        'buy_price' => $medicine->buy_price,
                        'sell_price' => $medicine->sell_price,
                        'is_base' => true,
                    ]);
            }
            return;
        }

        if (is_string($rawUnits)) {
            $decoded = json_decode($rawUnits, true);
            $rawUnits = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($rawUnits)) {
            return;
        }

        $medicine->medicineUnits()->delete();

        $cleaned = [];
        $seenNames = [];

        // Always include the base unit (conversion_quantity = 1)
        $baseKey = mb_strtolower(trim($medicine->unit));
        $seenNames[$baseKey] = true;
        $cleaned[] = [
            'unit_name' => trim($medicine->unit),
            'conversion_quantity' => 1,
            'buy_price' => (float) $medicine->buy_price,
            'sell_price' => (float) $medicine->sell_price,
            'barcode' => null,
            'is_base' => true,
            'sort_order' => 0,
        ];

        $order = 1;
        foreach ($rawUnits as $u) {
            if (!is_array($u)) continue;
            $uName = trim((string) ($u['unit_name'] ?? ''));
            $conv = (int) ($u['conversion_quantity'] ?? 0);
            if ($uName === '' || $conv < 1) continue;

            $key = mb_strtolower($uName);
            if (isset($seenNames[$key])) {
                // If user passed explicit barcode for base unit, update it
                if ($key === $baseKey && !empty($u['barcode'])) {
                    $cleaned[0]['barcode'] = trim((string) $u['barcode']);
                }
                continue;
            }

            $rawBuy = $u['buy_price'] ?? null;
            $rawSell = $u['sell_price'] ?? null;
            $resolvedBuy = ($rawBuy !== null && $rawBuy !== '')
                ? (float) $rawBuy
                : ((float) $medicine->buy_price * $conv);
            $resolvedSell = ($rawSell !== null && $rawSell !== '')
                ? (float) $rawSell
                : ((float) $medicine->sell_price * $conv);

            $seenNames[$key] = true;
            $cleaned[] = [
                'unit_name' => $uName,
                'conversion_quantity' => $conv,
                'buy_price' => max(0, $resolvedBuy),
                'sell_price' => max(0, $resolvedSell),
                'barcode' => !empty($u['barcode']) ? trim((string) $u['barcode']) : null,
                'is_base' => false,
                'sort_order' => $order++,
            ];
        }

        // Only persist rows in medicine_units if multi-unit (> 1 unit) is configured
        if (count($cleaned) > 1) {
            foreach ($cleaned as $row) {
                $medicine->medicineUnits()->create($row);
            }
        }
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:medicines,code'],
            'name' => ['required', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'category_id' => ['required', 'exists:categories,id'],
            'sp_category' => ['nullable', 'string', Rule::in(['biasa', 'prekursor', 'oot'])],
            'unit' => ['required', 'string', 'max:50'],
            'buy_price' => ['required', 'numeric', 'min:0'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'unit_conversions' => ['nullable'],
        ]);

        $validated['sp_category'] = $validated['sp_category'] ?? 'biasa';

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('medicines', 'public');
        }

        DB::transaction(function () use ($validated, $request) {
            $stock = (int) $validated['stock'];
            $rawUnits = $validated['unit_conversions'] ?? null;
            unset($validated['unit_conversions']);

            $medicine = Medicine::create($validated);
            $this->syncMedicineUnits($medicine, $rawUnits);

            if ($stock > 0) {
                $batchNumber = !empty($validated['batch_number'])
                    ? trim($validated['batch_number'])
                    : 'B-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $medicine->code), 0, 4)) . '-' . date('ym');

                $expiryDate = !empty($validated['expiry_date'])
                    ? $validated['expiry_date']
                    : Carbon::now()->addYear()->format('Y-m-d');

                $batch = MedicineBatch::create([
                    'medicine_id' => $medicine->id,
                    'batch_number' => $batchNumber,
                    'expiry_date' => $expiryDate,
                    'initial_stock' => $stock,
                    'current_stock' => $stock,
                    'buy_price' => $medicine->buy_price,
                    'notes' => 'Batch awal penambahan obat baru',
                ]);

                StockAdjustment::create([
                    'medicine_id' => $medicine->id,
                    'batch_id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'user_id' => $request->user()->id,
                    'type' => 'in',
                    'quantity' => $stock,
                    'stock_before' => 0,
                    'stock_after' => $stock,
                    'notes' => "Stok awal obat baru (Batch: {$batch->batch_number})",
                ]);

                $medicine->syncStockFromBatches();
            }
        });

        return redirect()->route('medicines.index')->with('success', 'Data obat berhasil ditambahkan.');
    }

    public function update(Request $request, Medicine $medicine): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('medicines')->ignore($medicine->id)],
            'name' => ['required', 'string', 'max:255'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'category_id' => ['required', 'exists:categories,id'],
            'sp_category' => ['nullable', 'string', Rule::in(['biasa', 'prekursor', 'oot'])],
            'unit' => ['required', 'string', 'max:50'],
            'buy_price' => ['required', 'numeric', 'min:0'],
            'sell_price' => ['required', 'numeric', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'expiry_date' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'unit_conversions' => ['nullable'],
            'convert_stock_multiplier' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $validated['sp_category'] = $validated['sp_category'] ?? ($medicine->sp_category ?: 'biasa');

        if ($request->boolean('remove_image')) {
            if ($medicine->image) {
                Storage::disk('public')->delete($medicine->image);
            }
            $validated['image'] = null;
        } elseif ($request->hasFile('image')) {
            if ($medicine->image) {
                Storage::disk('public')->delete($medicine->image);
            }
            $validated['image'] = $request->file('image')->store('medicines', 'public');
        }

        DB::transaction(function () use ($medicine, $validated, $request) {
            $rawUnits = $validated['unit_conversions'] ?? null;
            $multiplier = (int) ($validated['convert_stock_multiplier'] ?? 1);
            $oldUnit = $medicine->unit;
            $oldStock = $medicine->stock;
            unset($validated['unit_conversions'], $validated['convert_stock_multiplier']);

            $medicine->update($validated);

            if ($multiplier > 1) {
                foreach ($medicine->batches()->get() as $batch) {
                    $batch->update([
                        'initial_stock' => $batch->initial_stock * $multiplier,
                        'current_stock' => $batch->current_stock * $multiplier,
                    ]);
                }
                if ($medicine->batches()->exists()) {
                    $medicine->syncStockFromBatches();
                } else {
                    $medicine->update(['stock' => $oldStock * $multiplier]);
                }

                $newStock = $medicine->fresh()->stock;
                if ($newStock !== $oldStock) {
                    StockAdjustment::create([
                        'medicine_id' => $medicine->id,
                        'user_id' => $request->user()->id,
                        'type' => 'adjustment',
                        'quantity' => $newStock,
                        'unit_used' => $medicine->unit,
                        'unit_quantity' => $newStock,
                        'conversion_quantity' => 1,
                        'stock_before' => $oldStock,
                        'stock_after' => $newStock,
                        'notes' => "Konversi satuan stok dasar dari {$oldStock} {$oldUnit} ke {$newStock} {$medicine->unit} (x{$multiplier})",
                        'source_type' => 'unit_conversion',
                    ]);
                }
            }

            $this->syncMedicineUnits($medicine, $rawUnits);
        });

        return redirect()->route('medicines.index')->with('success', 'Data obat berhasil diperbarui.');
    }

    public function adjustStock(Request $request, Medicine $medicine): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['in', 'out', 'adjustment'])],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_name' => ['nullable', 'string', 'max:50'],
            'notes' => ['required', 'string', 'max:255'],
            'batch_mode' => ['nullable', 'string', Rule::in(['existing', 'new'])],
            'batch_id' => ['nullable', 'exists:medicine_batches,id'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
            'buy_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $currentStock = $medicine->stock;
        $type = $validated['type'];
        $unitQty = (int) $validated['quantity'];

        $chosenUnitName = $medicine->unit;
        $conversionQty = 1;
        if (!empty($validated['unit_name']) && $type !== 'adjustment') {
            foreach ($medicine->resolveAvailableUnits() as $u) {
                if (mb_strtolower($u['unit_name']) === mb_strtolower(trim($validated['unit_name']))) {
                    $chosenUnitName = $u['unit_name'];
                    $conversionQty = max(1, (int) $u['conversion_quantity']);
                    break;
                }
            }
        }

        $qty = $type === 'adjustment' ? $unitQty : ($unitQty * $conversionQty);

        try {
            DB::transaction(function () use ($medicine, $request, $type, $qty, $unitQty, $chosenUnitName, $conversionQty, $currentStock, $validated) {
                // Ensure legacy unbatched stock has a batch row before mutating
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

                $batch = null;

                if ($type === 'in') {
                    // Check if targeting existing batch or creating new batch
                    if (($validated['batch_mode'] ?? 'existing') !== 'new' && !empty($validated['batch_id'])) {
                        $batch = MedicineBatch::where('id', $validated['batch_id'])
                            ->where('medicine_id', $medicine->id)
                            ->first();

                        if ($batch) {
                            $batchBefore = $batch->current_stock;
                            $batch->increment('current_stock', $qty);
                            $batchAfter = $batch->current_stock;
                        }
                    } else {
                        // Create new batch
                        $batchNumber = !empty($validated['batch_number'])
                            ? trim($validated['batch_number'])
                            : 'B-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $medicine->code), 0, 4)) . '-' . date('ym');

                        $expiryDate = !empty($validated['expiry_date'])
                            ? $validated['expiry_date']
                            : Carbon::now()->addYear()->format('Y-m-d');

                        $buyPrice = !empty($validated['buy_price'])
                            ? (float) $validated['buy_price']
                            : (float) $medicine->buy_price;

                        $batch = MedicineBatch::create([
                            'medicine_id' => $medicine->id,
                            'batch_number' => $batchNumber,
                            'expiry_date' => $expiryDate,
                            'initial_stock' => $qty,
                            'current_stock' => $qty,
                            'buy_price' => $buyPrice,
                            'notes' => $validated['notes'],
                        ]);

                        $batchBefore = 0;
                        $batchAfter = $qty;
                    }

                    StockAdjustment::create([
                        'medicine_id' => $medicine->id,
                        'batch_id' => $batch?->id,
                        'batch_number' => $batch?->batch_number,
                        'user_id' => $request->user()->id,
                        'type' => 'in',
                        'quantity' => $qty,
                        'unit_used' => $chosenUnitName,
                        'unit_quantity' => $unitQty,
                        'conversion_quantity' => $conversionQty,
                        'stock_before' => $currentStock,
                        'stock_after' => $currentStock + $qty,
                        'notes' => $validated['notes'] . ($conversionQty > 1 ? " ({$unitQty} {$chosenUnitName})" : '') . ($batch ? " (Batch: {$batch->batch_number})" : ''),
                        'source_type' => 'manual',
                    ]);

                    $medicine->syncStockFromBatches();
                } elseif ($type === 'out') {
                    if ($qty > $currentStock) {
                        throw new Exception("Pengurangan stok ($qty) melebihi total stok tersedia ($currentStock).");
                    }

                    if (!empty($validated['batch_id'])) {
                        $batch = MedicineBatch::where('id', $validated['batch_id'])
                            ->where('medicine_id', $medicine->id)
                            ->first();

                        if ($batch) {
                            if ($qty > $batch->current_stock) {
                                throw new Exception("Pengurangan ($qty) melebihi sisa stok pada Batch {$batch->batch_number} ({$batch->current_stock}).");
                            }
                            $batch->decrement('current_stock', $qty);
                        }
                    } else {
                        // Auto deduct via FEFO
                        $needed = $qty;
                        $batches = $medicine->activeBatches()->get();
                        foreach ($batches as $b) {
                            if ($needed <= 0) break;
                            $deduct = min($b->current_stock, $needed);
                            $b->decrement('current_stock', $deduct);
                            $needed -= $deduct;
                            $batch = $b;
                        }
                    }

                    StockAdjustment::create([
                        'medicine_id' => $medicine->id,
                        'batch_id' => $batch?->id,
                        'batch_number' => $batch?->batch_number,
                        'user_id' => $request->user()->id,
                        'type' => 'out',
                        'quantity' => $qty,
                        'unit_used' => $chosenUnitName,
                        'unit_quantity' => $unitQty,
                        'conversion_quantity' => $conversionQty,
                        'stock_before' => $currentStock,
                        'stock_after' => $currentStock - $qty,
                        'notes' => $validated['notes'] . ($conversionQty > 1 ? " ({$unitQty} {$chosenUnitName})" : '') . ($batch ? " (Batch: {$batch->batch_number})" : ''),
                        'source_type' => 'manual',
                    ]);

                    $medicine->syncStockFromBatches();
                } else {
                    // adjustment: set target stock
                    if (!empty($validated['batch_id'])) {
                        $batch = MedicineBatch::where('id', $validated['batch_id'])
                            ->where('medicine_id', $medicine->id)
                            ->first();

                        if ($batch) {
                            $batch->update(['current_stock' => $qty]);
                        }
                    }

                    StockAdjustment::create([
                        'medicine_id' => $medicine->id,
                        'batch_id' => $batch?->id,
                        'batch_number' => $batch?->batch_number,
                        'user_id' => $request->user()->id,
                        'type' => 'adjustment',
                        'quantity' => $qty,
                        'stock_before' => $currentStock,
                        'stock_after' => $qty,
                        'notes' => $validated['notes'],
                    ]);

                    if ($batch) {
                        $medicine->syncStockFromBatches();
                    } else {
                        $medicine->update(['stock' => $qty]);
                    }
                }
            });
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('medicines.index')->with('success', 'Penyesuaian stok dan batch berhasil disimpan.');
    }

    public function storeBatch(Request $request, Medicine $medicine): RedirectResponse
    {
        $validated = $request->validate([
            'batch_number' => ['required', 'string', 'max:100'],
            'expiry_date' => ['required', 'date'],
            'stock' => ['required', 'integer', 'min:1'],
            'buy_price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($validated, $medicine, $request) {
            $qty = (int) $validated['stock'];

            // Ensure legacy unbatched stock has a batch row before mutating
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

            $batch = MedicineBatch::create([
                'medicine_id' => $medicine->id,
                'batch_number' => trim($validated['batch_number']),
                'expiry_date' => $validated['expiry_date'],
                'initial_stock' => $qty,
                'current_stock' => $qty,
                'buy_price' => $validated['buy_price'] ?? $medicine->buy_price,
                'notes' => $validated['notes'] ?? 'Penambahan batch baru',
            ]);

            StockAdjustment::create([
                'medicine_id' => $medicine->id,
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'user_id' => $request->user()->id,
                'type' => 'in',
                'quantity' => $qty,
                'stock_before' => $medicine->stock,
                'stock_after' => $medicine->stock + $qty,
                'notes' => "Tambah Batch Baru #{$batch->batch_number}",
            ]);

            $medicine->syncStockFromBatches();
        });

        return redirect()->route('medicines.index')->with('success', "Batch {$validated['batch_number']} berhasil ditambahkan.");
    }

    public function adjustmentsHistory(Request $request): Response
    {
        $search = $request->input('search');

        $adjustments = StockAdjustment::with(['medicine:id,code,name,unit', 'batch:id,batch_number,expiry_date', 'user:id,name'])
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('batch_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('medicine', function ($mq) use ($search) {
                            $mq->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Medicines/AdjustmentsHistory', [
            'adjustments' => $adjustments,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function destroy(Medicine $medicine): RedirectResponse
    {
        if ($medicine->saleItems()->exists()) {
            return redirect()->route('medicines.index')->with('error', 'Obat tidak dapat dihapus karena telah tercatat dalam riwayat transaksi penjualan.');
        }

        if ($medicine->purchaseOrderItems()->exists() || $medicine->purchaseReceivingItems()->exists()) {
            return redirect()->route('medicines.index')->with('error', 'Obat tidak dapat dihapus karena telah tercatat dalam riwayat Surat Pesanan atau Penerimaan Distributor.');
        }

        if ($medicine->prescriptionItemMedicines()->exists()) {
            return redirect()->route('medicines.index')->with('error', 'Obat tidak dapat dihapus karena telah tercatat dalam riwayat resep dokter.');
        }

        if ($medicine->image) {
            Storage::disk('public')->delete($medicine->image);
        }

        $medicine->delete();

        return redirect()->route('medicines.index')->with('success', 'Data obat berhasil dihapus.');
    }

    /**
     * Download Excel template for importing medicines.
     */
    public function downloadTemplate(): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import Obat');

        // Headers
        $headers = [
            'kode_obat',
            'nama_obat',
            'nama_generik',
            'kategori',
            'satuan',
            'harga_beli',
            'harga_jual',
            'stok',
            'stok_minimum',
            'nomor_batch',
            'tanggal_kadaluarsa',
            'lokasi_rak',
            'deskripsi',
        ];
        $sheet->fromArray([$headers], null, 'A1');

        // Styling header
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '059669'],
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
            ],
        ];
        $sheet->getStyle('A1:M1')->applyFromArray($headerStyle);

        // Sample Data Rows
        $samples = [
            [
                'OBT-001',
                'Paracetamol 500mg',
                'Paracetamol',
                'Analgesik & Antipiretik',
                'Strip',
                5000,
                8000,
                50,
                10,
                'B-PCT-2601',
                date('Y-m-d', strtotime('+1 year')),
                'Rak A-01',
                'Obat penurun demam dan pereda nyeri',
            ],
            [
                'OBT-002',
                'Amoxicillin 500mg',
                'Amoxicillin Trihydrate',
                'Antibiotik',
                'Strip',
                12000,
                18000,
                30,
                5,
                'B-AMX-2602',
                date('Y-m-d', strtotime('+18 months')),
                'Rak B-02',
                'Antibiotik spektrum luas dengan resep dokter',
            ],
            [
                'OBT-003',
                'Antasida Doen Tablet',
                'Al(OH)3 & Mg(OH)2',
                'Obat Lambung / Maag',
                'Strip',
                3500,
                6000,
                40,
                10,
                'B-ATD-2603',
                date('Y-m-d', strtotime('+2 years')),
                'Rak A-03',
                'Mengurangi gejala sakit maag dan asam lambung',
            ],
        ];

        $sheet->fromArray($samples, null, 'A2');

        // Auto size columns
        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'template_import_obat_' . date('Ymd_His') . '.xlsx';
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $filename;
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, 'template_import_obat.xlsx')->deleteFileAfterSend(true);
    }

    /**
     * Import medicines and stock from Excel or CSV file.
     */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $file = $request->file('file');

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca berkas Excel: ' . $e->getMessage());
        }

        if (empty($rows) || count($rows) < 2) {
            return back()->with('error', 'Berkas Excel kosong atau tidak memiliki baris data.');
        }

        // Header mapping (row 1)
        $headerRow = array_shift($rows);
        $columnMap = [];
        foreach ($headerRow as $colLetter => $headerName) {
            if ($headerName === null) continue;
            $normalized = strtolower(trim(preg_replace('/[^a-zA-Z0-9]/', '_', (string) $headerName)));
            $columnMap[$normalized] = $colLetter;
        }

        $getVal = function ($row, array $keys, $default = null) use ($columnMap) {
            foreach ($keys as $k) {
                if (isset($columnMap[$k]) && isset($row[$columnMap[$k]])) {
                    $val = trim((string) $row[$columnMap[$k]]);
                    if ($val !== '') return $val;
                }
            }
            return $default;
        };

        $createdCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;

        DB::beginTransaction();
        try {
            foreach ($rows as $rowIndex => $row) {
                $code = $getVal($row, ['kode_obat', 'kode', 'code', 'barcode', 'sku']);
                $name = $getVal($row, ['nama_obat', 'nama', 'name', 'nama_produk']);

                if (empty($code) && empty($name)) {
                    continue; // Skip empty row
                }

                if (empty($code) || empty($name)) {
                    $skippedCount++;
                    continue;
                }

                $categoryName = $getVal($row, ['kategori', 'category', 'golongan', 'kategori_obat'], 'Umum');
                $categorySlug = \Illuminate\Support\Str::slug($categoryName) ?: 'kat-' . substr(md5($categoryName), 0, 6);
                $category = Category::firstOrCreate(
                    ['name' => $categoryName],
                    ['slug' => $categorySlug, 'description' => 'Dibuat otomatis dari impor data obat']
                );

                $genericName = $getVal($row, ['nama_generik', 'generik', 'generic_name']);
                $unit = $getVal($row, ['satuan', 'unit', 'kemasan'], 'Pcs');
                $buyPrice = (float) str_replace([',', ' '], '', $getVal($row, ['harga_beli', 'buy_price', 'modal', 'hpp'], 0));
                $sellPrice = (float) str_replace([',', ' '], '', $getVal($row, ['harga_jual', 'sell_price', 'harga'], 0));
                $stockInput = (int) $getVal($row, ['stok', 'stock', 'jumlah', 'qty'], 0);
                $minStock = (int) $getVal($row, ['stok_minimum', 'min_stock', 'minimum'], 5);
                $batchNumber = $getVal($row, ['nomor_batch', 'batch', 'batch_number', 'no_batch']);
                $expiryDate = $getVal($row, ['tanggal_kadaluarsa', 'expiry_date', 'exp_date', 'kadaluarsa', 'expired']);
                $location = $getVal($row, ['lokasi_rak', 'location', 'rak', 'lokasi']);
                $description = $getVal($row, ['deskripsi', 'description', 'keterangan']);

                // Parse expiry date if present
                $parsedExpiry = null;
                if (!empty($expiryDate)) {
                    try {
                        if (is_numeric($expiryDate)) {
                            $parsedExpiry = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($expiryDate)->format('Y-m-d');
                        } else {
                            $parsedExpiry = Carbon::parse($expiryDate)->format('Y-m-d');
                        }
                    } catch (\Throwable $e) {
                        $parsedExpiry = Carbon::now()->addYear()->format('Y-m-d');
                    }
                }

                $medicine = Medicine::where('code', $code)->first();

                if ($medicine) {
                    // Update existing medicine
                    $medicine->update([
                        'name' => $name,
                        'category_id' => $category->id,
                        'generic_name' => $genericName ?? $medicine->generic_name,
                        'unit' => $unit,
                        'buy_price' => $buyPrice > 0 ? $buyPrice : $medicine->buy_price,
                        'sell_price' => $sellPrice > 0 ? $sellPrice : $medicine->sell_price,
                        'min_stock' => $minStock,
                        'location' => $location ?? $medicine->location,
                        'description' => $description ?? $medicine->description,
                        'expiry_date' => $parsedExpiry ?? $medicine->expiry_date,
                    ]);

                    if ($stockInput > 0) {
                        $batchNo = !empty($batchNumber)
                            ? trim($batchNumber)
                            : 'IMP-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $code), 0, 4)) . '-' . date('ymd');

                        $batchExp = $parsedExpiry ?? Carbon::now()->addYear()->format('Y-m-d');

                        $batch = MedicineBatch::create([
                            'medicine_id' => $medicine->id,
                            'batch_number' => $batchNo,
                            'expiry_date' => $batchExp,
                            'initial_stock' => $stockInput,
                            'current_stock' => $stockInput,
                            'buy_price' => $medicine->buy_price,
                            'notes' => 'Tambahan stok via impor berkas',
                        ]);

                        $stockBefore = $medicine->stock;
                        $medicine->increment('stock', $stockInput);

                        StockAdjustment::create([
                            'medicine_id' => $medicine->id,
                            'batch_id' => $batch->id,
                            'batch_number' => $batchNo,
                            'user_id' => auth()->id(),
                            'type' => 'in',
                            'quantity' => $stockInput,
                            'stock_before' => $stockBefore,
                            'stock_after' => $stockBefore + $stockInput,
                            'notes' => 'Stok masuk via impor data obat (Batch: ' . $batchNo . ')',
                        ]);

                        if (method_exists($medicine, 'syncStockFromBatches')) {
                            $medicine->syncStockFromBatches();
                        }
                    }

                    $updatedCount++;
                } else {
                    // Create new medicine
                    $medicine = Medicine::create([
                        'code' => $code,
                        'name' => $name,
                        'category_id' => $category->id,
                        'generic_name' => $genericName,
                        'unit' => $unit,
                        'buy_price' => $buyPrice,
                        'sell_price' => $sellPrice,
                        'stock' => $stockInput,
                        'min_stock' => $minStock,
                        'expiry_date' => $parsedExpiry,
                        'location' => $location,
                        'description' => $description,
                    ]);

                    if ($stockInput > 0) {
                        $batchNo = !empty($batchNumber)
                            ? trim($batchNumber)
                            : 'B-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $code), 0, 4)) . '-' . date('ym');

                        $batchExp = $parsedExpiry ?? Carbon::now()->addYear()->format('Y-m-d');

                        $batch = MedicineBatch::create([
                            'medicine_id' => $medicine->id,
                            'batch_number' => $batchNo,
                            'expiry_date' => $batchExp,
                            'initial_stock' => $stockInput,
                            'current_stock' => $stockInput,
                            'buy_price' => $medicine->buy_price,
                            'notes' => 'Stok awal impor berkas',
                        ]);

                        StockAdjustment::create([
                            'medicine_id' => $medicine->id,
                            'batch_id' => $batch->id,
                            'batch_number' => $batchNo,
                            'user_id' => auth()->id(),
                            'type' => 'in',
                            'quantity' => $stockInput,
                            'stock_before' => 0,
                            'stock_after' => $stockInput,
                            'notes' => 'Stok awal via impor berkas Excel (Batch: ' . $batchNo . ')',
                        ]);

                        if (method_exists($medicine, 'syncStockFromBatches')) {
                            $medicine->syncStockFromBatches();
                        }
                    }

                    $createdCount++;
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan saat memproses data impor: ' . $e->getMessage());
        }

        $msg = "Impor data selesai: {$createdCount} obat baru ditambahkan, {$updatedCount} obat diperbarui.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} baris dilewati karena kode/nama tidak lengkap).";
        }

        return back()->with('success', $msg);
    }

    /**
     * Export medicine stock & batch data to a formatted Excel (.xlsx) workbook.
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$query, $search, $categoryId, $status] = $this->buildFilteredMedicineQuery($request);

        $medicines = $query->orderBy('name')->get();
        $pharmacyName = strtoupper(PharmacyProfile::query()->value('name') ?: 'APOTEK SEHAT');

        $filterParts = [];
        if ($status && $status !== 'all') {
            $statusLabels = [
                'low_stock' => 'Stok Menipis',
                'out_of_stock' => 'Stok Habis',
                'expiring' => 'Hampir Kadaluarsa',
            ];
            $filterParts[] = 'Status: ' . ($statusLabels[$status] ?? $status);
        }
        if ($categoryId) {
            $catName = Category::query()->where('id', $categoryId)->value('name');
            if ($catName) {
                $filterParts[] = 'Kategori: ' . $catName;
            }
        }
        if ($search) {
            $filterParts[] = 'Pencarian: "' . $search . '"';
        }
        $filterSummary = $filterParts ? implode(' | ', $filterParts) : 'Semua Data Obat';

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($pharmacyName)
            ->setTitle('Laporan Data Stok Obat')
            ->setSubject('Data Stok & Batch Obat');

        // =========================================================
        // SHEET 1: Data Stok Obat (Ringkasan per Obat untuk Cek/Opname)
        // =========================================================
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Stok Obat');

        $sheet->setCellValue('A1', "{$pharmacyName} — LAPORAN DATA STOK OBAT");
        $sheet->mergeCells('A1:N1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $sheet->setCellValue('A2', 'Dicetak: ' . Carbon::now()->format('d/m/Y H:i') . ' | Filter: ' . $filterSummary);
        $sheet->mergeCells('A2:N2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(8);

        $headers = [
            'No',
            'Kode Obat',
            'Nama Obat',
            'Nama Generik',
            'Kategori',
            'Lokasi Rak',
            'Satuan',
            'Stok Saat Ini',
            'Stok Min',
            'Status Stok',
            'Harga Beli (Rp)',
            'Harga Jual (Rp)',
            'Nilai Stok Beli (Rp)',
            'Kadaluarsa Terdekat',
        ];
        $sheet->fromArray([$headers], null, 'A4');
        $sheet->getStyle('A4:N4')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0F766E'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '0D9488'],
                ],
            ],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(28);

        $row = 5;
        $no = 1;
        foreach ($medicines as $medicine) {
            $stock = (int) $medicine->stock;
            $minStock = (int) $medicine->min_stock;

            if ($stock <= 0) {
                $stockStatus = 'Stok Habis';
                $statusColors = ['fill' => 'FEE2E2', 'font' => '991B1B'];
            } elseif ($stock <= $minStock) {
                $stockStatus = 'Stok Menipis';
                $statusColors = ['fill' => 'FEF3C7', 'font' => '92400E'];
            } else {
                $stockStatus = 'Aman';
                $statusColors = ['fill' => 'DCFCE7', 'font' => '166534'];
            }

            $nearestExpiry = $medicine->batches
                ->where('current_stock', '>', 0)
                ->sortBy('expiry_date')
                ->first()?->expiry_date
                ?? $medicine->expiry_date;

            $expiryFormatted = $nearestExpiry ? Carbon::parse($nearestExpiry)->format('d/m/Y') : '-';

            $sheet->setCellValueExplicit("A{$row}", $no++, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("B{$row}", (string) $medicine->code, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$row}", (string) $medicine->name, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$row}", (string) ($medicine->generic_name ?: '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$row}", (string) ($medicine->category->name ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("F{$row}", (string) ($medicine->location ?: '-'), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$row}", (string) $medicine->unit, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("H{$row}", $stock, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("I{$row}", $minStock, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("J{$row}", $stockStatus, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("K{$row}", (float) $medicine->buy_price, DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("L{$row}", (float) $medicine->sell_price, DataType::TYPE_NUMERIC);
            $sheet->setCellValue("M{$row}", "=H{$row}*K{$row}");
            $sheet->setCellValueExplicit("N{$row}", $expiryFormatted, DataType::TYPE_STRING);

            $rowBg = ($row % 2 === 0) ? 'F8FAFC' : 'FFFFFF';
            $sheet->getStyle("A{$row}:N{$row}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $rowBg],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CBD5E1'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);

            $sheet->getStyle("J{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => $statusColors['font']]],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $statusColors['fill']],
                ],
            ]);

            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("N{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$row}:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("K{$row}:M{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$row}:I{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("K{$row}:M{$row}")->getNumberFormat()->setFormatCode('#,##0');

            $sheet->getRowDimension($row)->setRowHeight(20);
            $row++;
        }

        $lastDataRow = $row - 1;
        if ($lastDataRow >= 5) {
            $sheet->setCellValue("A{$row}", 'TOTAL');
            $sheet->mergeCells("A{$row}:G{$row}");
            $sheet->setCellValue("H{$row}", "=SUM(H5:H{$lastDataRow})");
            $sheet->setCellValue("M{$row}", "=SUM(M5:M{$lastDataRow})");
            $sheet->getStyle("A{$row}:N{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '94A3B8'],
                    ],
                    'top' => [
                        'borderStyle' => Border::BORDER_MEDIUM,
                        'color' => ['rgb' => '475569'],
                    ],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("M{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("M{$row}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getRowDimension($row)->setRowHeight(24);

            $sheet->setAutoFilter("A4:N{$lastDataRow}");
        } else {
            $sheet->setCellValue('A5', 'Tidak ada data obat yang sesuai dengan filter.');
            $sheet->mergeCells('A5:N5');
            $sheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getRowDimension(5)->setRowHeight(24);
        }

        $sheet->freezePane('A5');

        $colWidths = [
            'A' => 6,
            'B' => 14,
            'C' => 28,
            'D' => 22,
            'E' => 20,
            'F' => 13,
            'G' => 11,
            'H' => 14,
            'I' => 11,
            'J' => 15,
            'K' => 16,
            'L' => 16,
            'M' => 20,
            'N' => 18,
        ];
        foreach ($colWidths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        // =========================================================
        // SHEET 2: Detail Batch (FEFO)
        // =========================================================
        $batchSheet = $spreadsheet->createSheet();
        $batchSheet->setTitle('Detail Batch (FEFO)');

        $batchSheet->setCellValue('A1', "{$pharmacyName} — DETAIL BATCH & KADALUARSA (URUTAN FEFO)");
        $batchSheet->mergeCells('A1:J1');
        $batchSheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $batchSheet->getRowDimension(1)->setRowHeight(26);

        $batchSheet->setCellValue('A2', 'Dicetak: ' . Carbon::now()->format('d/m/Y H:i') . ' | Filter: ' . $filterSummary);
        $batchSheet->mergeCells('A2:J2');
        $batchSheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $batchSheet->getRowDimension(2)->setRowHeight(18);
        $batchSheet->getRowDimension(3)->setRowHeight(8);

        $batchHeaders = [
            'No',
            'Kode Obat',
            'Nama Obat',
            'Nomor Batch',
            'Tanggal Kadaluarsa',
            'Sisa Hari',
            'Stok Awal',
            'Stok Tersisa',
            'Harga Beli Batch (Rp)',
            'Status Batch',
        ];
        $batchSheet->fromArray([$batchHeaders], null, 'A4');
        $batchSheet->getStyle('A4:J4')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E293B'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '334155'],
                ],
            ],
        ]);
        $batchSheet->getRowDimension(4)->setRowHeight(28);

        $today = Carbon::today();
        $bRow = 5;
        $bNo = 1;
        foreach ($medicines as $medicine) {
            foreach ($medicine->batches->sortBy('expiry_date') as $batch) {
                $expDate = $batch->expiry_date ? Carbon::parse($batch->expiry_date) : null;
                $daysLeft = $expDate ? (int) $today->diffInDays($expDate, false) : null;

                if ((int) $batch->current_stock <= 0) {
                    $batchStatus = 'Habis';
                    $bStatusColor = ['fill' => 'F1F5F9', 'font' => '475569'];
                } elseif ($daysLeft !== null && $daysLeft < 0) {
                    $batchStatus = 'Kadaluarsa';
                    $bStatusColor = ['fill' => 'FEE2E2', 'font' => '991B1B'];
                } elseif ($daysLeft !== null && $daysLeft <= 30) {
                    $batchStatus = 'Kritis (<=30 Hari)';
                    $bStatusColor = ['fill' => 'FFEDD5', 'font' => '9A3412'];
                } elseif ($daysLeft !== null && $daysLeft <= 90) {
                    $batchStatus = 'Hampir ED (<=90 Hari)';
                    $bStatusColor = ['fill' => 'FEF3C7', 'font' => '92400E'];
                } else {
                    $batchStatus = 'Aman';
                    $bStatusColor = ['fill' => 'DCFCE7', 'font' => '166534'];
                }

                $batchSheet->setCellValueExplicit("A{$bRow}", $bNo++, DataType::TYPE_NUMERIC);
                $batchSheet->setCellValueExplicit("B{$bRow}", (string) $medicine->code, DataType::TYPE_STRING);
                $batchSheet->setCellValueExplicit("C{$bRow}", (string) $medicine->name, DataType::TYPE_STRING);
                $batchSheet->setCellValueExplicit("D{$bRow}", (string) $batch->batch_number, DataType::TYPE_STRING);
                $batchSheet->setCellValueExplicit("E{$bRow}", $expDate ? $expDate->format('d/m/Y') : '-', DataType::TYPE_STRING);
                if ($daysLeft !== null) {
                    $batchSheet->setCellValueExplicit("F{$bRow}", $daysLeft, DataType::TYPE_NUMERIC);
                } else {
                    $batchSheet->setCellValueExplicit("F{$bRow}", '-', DataType::TYPE_STRING);
                }
                $batchSheet->setCellValueExplicit("G{$bRow}", (int) $batch->initial_stock, DataType::TYPE_NUMERIC);
                $batchSheet->setCellValueExplicit("H{$bRow}", (int) $batch->current_stock, DataType::TYPE_NUMERIC);
                $batchSheet->setCellValueExplicit("I{$bRow}", (float) $batch->buy_price, DataType::TYPE_NUMERIC);
                $batchSheet->setCellValueExplicit("J{$bRow}", $batchStatus, DataType::TYPE_STRING);

                $rowBg = ($bRow % 2 === 0) ? 'F8FAFC' : 'FFFFFF';
                $batchSheet->getStyle("A{$bRow}:J{$bRow}")->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => $rowBg],
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => 'CBD5E1'],
                        ],
                    ],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $batchSheet->getStyle("J{$bRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => $bStatusColor['font']]],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => $bStatusColor['fill']],
                    ],
                ]);

                $batchSheet->getStyle("A{$bRow}:B{$bRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $batchSheet->getStyle("D{$bRow}:E{$bRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $batchSheet->getStyle("J{$bRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $batchSheet->getStyle("F{$bRow}:I{$bRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $batchSheet->getStyle("F{$bRow}:I{$bRow}")->getNumberFormat()->setFormatCode('#,##0');

                $batchSheet->getRowDimension($bRow)->setRowHeight(20);
                $bRow++;
            }
        }

        $lastBatchRow = $bRow - 1;
        if ($lastBatchRow >= 5) {
            $batchSheet->setAutoFilter("A4:J{$lastBatchRow}");
        } else {
            $batchSheet->setCellValue('A5', 'Belum ada data batch untuk obat yang dipilih.');
            $batchSheet->mergeCells('A5:J5');
            $batchSheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $batchSheet->getRowDimension(5)->setRowHeight(24);
        }

        $batchSheet->freezePane('A5');
        foreach ([
            'A' => 6,
            'B' => 14,
            'C' => 28,
            'D' => 18,
            'E' => 18,
            'F' => 12,
            'G' => 12,
            'H' => 14,
            'I' => 20,
            'J' => 22,
        ] as $col => $width) {
            $batchSheet->getColumnDimension($col)->setWidth($width);
        }
        $batchSheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $spreadsheet->setActiveSheetIndex(0);

        $downloadName = 'data_stok_obat_' . date('Ymd_His') . '.xlsx';
        $tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'export_stok_' . uniqid('', true) . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $downloadName)->deleteFileAfterSend(true);
    }
}

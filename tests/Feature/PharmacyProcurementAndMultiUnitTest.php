<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceiving;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PharmacyProcurementAndMultiUnitTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_crud_and_delete_protection(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $kasir = User::factory()->create(['role' => 'kasir']);

        // Kasir is forbidden
        $this->actingAs($kasir)->get('/suppliers')->assertForbidden();
        $this->actingAs($kasir)->post('/suppliers', ['name' => 'PT PBF'])->assertForbidden();

        // Operator can create supplier
        $this->actingAs($operator)->post('/suppliers', [
            'name' => 'PT Kimia Farma Trading',
            'contact_person' => 'Budi Sales',
            'phone' => '08123456789',
            'default_term_days' => 30,
        ])->assertRedirect('/suppliers');

        $supplier = Supplier::where('name', 'PT Kimia Farma Trading')->firstOrFail();
        $this->assertNotEmpty($supplier->code);
        $this->assertEquals(30, $supplier->default_term_days);

        // Update supplier
        $this->actingAs($operator)->put("/suppliers/{$supplier->id}", [
            'code' => $supplier->code,
            'name' => 'PT Kimia Farma Trading & Distribution',
            'default_term_days' => 45,
            'is_active' => true,
        ])->assertRedirect('/suppliers');

        $this->assertEquals(45, $supplier->fresh()->default_term_days);

        // Delete unused supplier succeeds
        $tempSup = Supplier::create([
            'code' => 'SUP-TEMP',
            'name' => 'Supplier Sementara',
        ]);
        $this->actingAs($operator)->delete("/suppliers/{$tempSup->id}")->assertRedirect('/suppliers');
        $this->assertDatabaseMissing('suppliers', ['id' => $tempSup->id]);
    }

    public function test_two_stage_sp_and_receiving_separates_oot_prekursor_biasa_and_updates_stock(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $category = Category::create(['name' => 'Obat Batuk', 'slug' => 'obat-batuk']);

        $supplier = Supplier::create([
            'code' => 'SUP-001',
            'name' => 'PT Enseval Putera Megatrading',
            'default_term_days' => 30,
        ]);

        // Create Prekursor Medicine with Multi-Units: Tab (1), Strip (10), Box (100)
        $this->actingAs($operator)->post('/medicines', [
            'code' => 'MED-PRK-01',
            'name' => 'Tremenza Tablet',
            'category_id' => $category->id,
            'sp_category' => 'prekursor',
            'unit' => 'Tab',
            'buy_price' => 1200,
            'sell_price' => 2000,
            'stock' => 0,
            'min_stock' => 10,
            'unit_conversions' => [
                ['unit_name' => 'Strip', 'conversion_quantity' => 10, 'buy_price' => 12000, 'sell_price' => 18500],
                ['unit_name' => 'Box', 'conversion_quantity' => 100, 'buy_price' => 115000, 'sell_price' => 175000],
            ],
        ])->assertRedirect('/medicines');

        $medPrekursor = Medicine::where('code', 'MED-PRK-01')->firstOrFail();
        $this->assertEquals('prekursor', $medPrekursor->sp_category);
        $this->assertCount(3, $medPrekursor->resolveAvailableUnits());

        // Create OOT Medicine
        $medOot = Medicine::create([
            'category_id' => $category->id,
            'sp_category' => 'oot',
            'code' => 'MED-OOT-01',
            'name' => 'Tramadol 50mg',
            'unit' => 'Strip',
            'buy_price' => 8000,
            'sell_price' => 14000,
            'stock' => 0,
            'min_stock' => 5,
        ]);

        // TAHAP 1A: Buat Surat Pesanan Prekursor (Pesan 3 Box Tremenza)
        $this->actingAs($operator)->post('/procurement/orders', [
            'sp_type' => 'prekursor',
            'sp_date' => Carbon::today()->toDateString(),
            'supplier_id' => $supplier->id,
            'notes' => 'Pesanan Prekursor Bulanan',
            'items' => [
                [
                    'medicine_id' => $medPrekursor->id,
                    'unit_name' => 'Box',
                    'quantity_ordered' => 3,
                    'estimated_buy_price' => 115000,
                ],
            ],
        ])->assertSessionHas('success');

        $spPrekursor = PurchaseOrder::where('sp_type', 'prekursor')->firstOrFail();
        $this->assertStringStartsWith('SP-PRK-', $spPrekursor->sp_number);
        $this->assertEquals('ordered', $spPrekursor->status);

        // Cetak PDF Surat Pesanan Prekursor
        $pdfRes = $this->actingAs($operator)->get("/procurement/orders/{$spPrekursor->id}/pdf");
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', $pdfRes->headers->get('content-type'));

        // TAHAP 1B: Buat Surat Pesanan OOT
        $this->actingAs($operator)->post('/procurement/orders', [
            'sp_type' => 'oot',
            'sp_date' => Carbon::today()->toDateString(),
            'supplier_id' => $supplier->id,
            'items' => [
                [
                    'medicine_id' => $medOot->id,
                    'unit_name' => 'Strip',
                    'quantity_ordered' => 10,
                    'estimated_buy_price' => 8000,
                ],
            ],
        ])->assertSessionHas('success');

        $spOot = PurchaseOrder::where('sp_type', 'oot')->firstOrFail();

        // TAHAP 2: Terima Barang dari SP Prekursor (3 Box = 300 Tab, Hutang Tempo)
        $dueDate = Carbon::today()->addDays(14)->toDateString();
        $poItem = $spPrekursor->items()->first();

        $this->actingAs($operator)->post('/procurement/receivings', [
            'purchase_order_id' => $spPrekursor->id,
            'invoice_number' => 'FAK-EPM-2026-001',
            'receiving_date' => Carbon::today()->toDateString(),
            'payment_type' => 'credit',
            'due_date' => $dueDate,
            'discount_amount' => 5000,
            'tax_amount' => 0,
            'items' => [
                [
                    'purchase_order_item_id' => $poItem->id,
                    'medicine_id' => $medPrekursor->id,
                    'unit_name' => 'Box',
                    'quantity_received' => 3,
                    'buy_price' => 115000,
                    'discount_percent' => 0,
                    'batch_number' => 'BATCH-TRM-01',
                    'expiry_date' => Carbon::today()->addYears(2)->toDateString(),
                ],
            ],
        ])->assertSessionHas('success');

        // Verify stock incremented by 3 Box * 100 Tab = 300 Tab!
        $this->assertEquals(300, $medPrekursor->fresh()->stock);
        $this->assertEquals('received', $spPrekursor->fresh()->status);

        // Supplier cannot be deleted once linked to SP/Receiving
        $this->actingAs($operator)->delete("/suppliers/{$supplier->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);

        // TAHAP 2B: Terima Barang dari SP OOT dengan Tunai Lunas (otomatis catat Keuangan & Arus Kas)
        $ootItem = $spOot->items()->first();
        $this->actingAs($operator)->post('/procurement/receivings', [
            'purchase_order_id' => $spOot->id,
            'invoice_number' => 'FAK-EPM-2026-002',
            'receiving_date' => Carbon::today()->toDateString(),
            'payment_type' => 'cash',
            'payment_method' => 'transfer',
            'items' => [
                [
                    'purchase_order_item_id' => $ootItem->id,
                    'medicine_id' => $medOot->id,
                    'unit_name' => 'Strip',
                    'quantity_received' => 10,
                    'buy_price' => 8000,
                    'batch_number' => 'BATCH-OOT-01',
                    'expiry_date' => Carbon::today()->addYears(2)->toDateString(),
                ],
            ],
        ])->assertSessionHas('success');

        $this->assertEquals(10, $medOot->fresh()->stock);

        // Verify automatic expense record for cash purchase
        $this->assertDatabaseHas('financial_transactions', [
            'type' => 'expense',
            'category' => 'pembelian_obat',
            'amount' => 80000,
            'reference_number' => 'FAK-EPM-2026-002',
        ]);

        // Verify Incoming Medicine Report separates Prekursor vs OOT
        $resPrekursor = $this->actingAs($operator)->get('/reports/incoming-medicines?period=monthly&sp_type=prekursor');
        $resPrekursor->assertOk();
        $itemsPrekursor = $resPrekursor->viewData('page')['props']['items']['data'];
        $this->assertCount(1, $itemsPrekursor);
        $this->assertEquals('FAK-EPM-2026-001', $itemsPrekursor[0]['purchase_receiving']['invoice_number']);

        $resOot = $this->actingAs($operator)->get('/reports/incoming-medicines?period=monthly&sp_type=oot');
        $resOot->assertOk();
        $itemsOot = $resOot->viewData('page')['props']['items']['data'];
        $this->assertCount(1, $itemsOot);
        $this->assertEquals('FAK-EPM-2026-002', $itemsOot[0]['purchase_receiving']['invoice_number']);

        // Verify PDF and Excel exports of Incoming Medicine Report
        $this->actingAs($operator)->get('/reports/incoming-medicines/export/pdf')->assertOk();
        $this->actingAs($operator)->get('/reports/incoming-medicines/export/excel')->assertOk();
    }

    public function test_debt_report_is_admin_only_and_payment_auto_records_financial_expense(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $kasir = User::factory()->create(['role' => 'kasir']);

        $supplier = Supplier::create([
            'code' => 'SUP-DEBT',
            'name' => 'PT Bina San Prima',
        ]);

        $receivingOverdue = PurchaseReceiving::create([
            'receiving_number' => 'RCV-20261201-0001',
            'supplier_id' => $supplier->id,
            'sp_type' => 'biasa',
            'invoice_number' => 'INV-OVERDUE-01',
            'receiving_date' => Carbon::today()->subDays(35)->toDateString(),
            'payment_type' => 'credit',
            'due_date' => Carbon::today()->subDays(5)->toDateString(),
            'payment_status' => 'unpaid',
            'subtotal' => 500000,
            'grand_total' => 500000,
            'paid_amount' => 0,
            'remaining_debt' => 500000,
            'received_by' => $operator->id,
        ]);

        $receivingUpcoming = PurchaseReceiving::create([
            'receiving_number' => 'RCV-20261228-0002',
            'supplier_id' => $supplier->id,
            'sp_type' => 'biasa',
            'invoice_number' => 'INV-UPCOMING-02',
            'receiving_date' => Carbon::today()->subDays(2)->toDateString(),
            'payment_type' => 'credit',
            'due_date' => Carbon::today()->addDays(20)->toDateString(),
            'payment_status' => 'unpaid',
            'subtotal' => 300000,
            'grand_total' => 300000,
            'paid_amount' => 0,
            'remaining_debt' => 300000,
            'received_by' => $operator->id,
        ]);

        // Authorization Gate: Guest -> 302, Operator -> 403, Kasir -> 403, Admin -> 200
        $this->get('/debts')->assertRedirect('/login');
        $this->actingAs($operator)->get('/debts')->assertForbidden();
        $this->actingAs($operator)->post("/debts/{$receivingOverdue->id}/pay", [])->assertForbidden();
        $this->actingAs($kasir)->get('/debts')->assertForbidden();

        $resAdmin = $this->actingAs($admin)->get('/debts');
        $resAdmin->assertOk();
        $props = $resAdmin->viewData('page')['props'];
        $this->assertEquals(800000, $props['summary']['totalRemainingDebt']);
        $this->assertEquals(500000, $props['summary']['overdueAmount']);
        // Sorted by earliest due date first (overdue first)
        $this->assertEquals('INV-OVERDUE-01', $props['debts']['data'][0]['invoice_number']);

        // 1. Partial payment (Cicilan Rp 200.000) -> auto creates FinancialTransaction
        $this->actingAs($admin)->post("/debts/{$receivingOverdue->id}/pay", [
            'amount' => 200000,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_method' => 'transfer',
            'reference_number' => 'TRF-001',
            'notes' => 'Cicilan pertama',
        ])->assertSessionHas('success');

        $this->assertEquals('partial', $receivingOverdue->fresh()->payment_status);
        $this->assertEquals(300000, $receivingOverdue->fresh()->remaining_debt);
        $this->assertDatabaseHas('financial_transactions', [
            'type' => 'expense',
            'category' => 'pembelian_obat',
            'amount' => 200000,
            'reference_number' => 'TRF-001',
        ]);

        // 2. Full remaining settlement (Pelunasan Rp 300.000)
        $this->actingAs($admin)->post("/debts/{$receivingOverdue->id}/pay", [
            'amount' => 300000,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_method' => 'cash',
        ])->assertSessionHas('success');

        $this->assertEquals('paid', $receivingOverdue->fresh()->payment_status);
        $this->assertEquals(0, $receivingOverdue->fresh()->remaining_debt);
        $this->assertEquals(2, FinancialTransaction::where('category', 'pembelian_obat')->count());

        // Exports work for Admin
        $this->actingAs($admin)->get('/debts/export/pdf')->assertOk();
        $this->actingAs($admin)->get('/debts/export/excel')->assertOk();
    }

    public function test_multi_unit_dispensing_with_distinct_prices_and_outgoing_report_breakdown(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $category = Category::create(['name' => 'Analgesik', 'slug' => 'analgesik']);

        // Create Paracetamol with base unit Tab (Rp 800), Strip = 10 Tab (Rp 7.000), Box = 100 Tab (Rp 65.000)
        // Initial stock = 250 Tab
        $this->actingAs($admin)->post('/medicines', [
            'code' => 'PCT-MULTI',
            'name' => 'Paracetamol Multi Satuan',
            'category_id' => $category->id,
            'unit' => 'Tab',
            'buy_price' => 400,
            'sell_price' => 800,
            'stock' => 250,
            'min_stock' => 20,
            'expiry_date' => Carbon::today()->addYear()->toDateString(),
            'unit_conversions' => [
                ['unit_name' => 'Strip', 'conversion_quantity' => 10, 'buy_price' => 4000, 'sell_price' => 7000],
                ['unit_name' => 'Box', 'conversion_quantity' => 100, 'buy_price' => 40000, 'sell_price' => 65000],
            ],
        ])->assertRedirect('/medicines');

        $med = Medicine::where('code', 'PCT-MULTI')->firstOrFail();
        $this->assertEquals(250, $med->stock);

        // POS Checkout: Customer buys 1 Box (Rp 65.000 = 100 Tab) + 2 Strip (2 x Rp 7.000 = Rp 14.000 = 20 Tab) + 5 Tab (5 x Rp 800 = Rp 4.000 = 5 Tab)
        // Expected Total = 65.000 + 14.000 + 4.000 = Rp 83.000
        // Expected Base Stock Deducted = 100 + 20 + 5 = 125 Tab -> Remaining Stock = 125 Tab
        $this->actingAs($kasir)->post('/pos', [
            'customer_name' => 'Pelanggan Multi Satuan',
            'payment_method' => 'cash',
            'cash_paid' => 100000,
            'discount' => 0,
            'items' => [
                ['medicine_id' => $med->id, 'unit_name' => 'Box', 'quantity' => 1],
                ['medicine_id' => $med->id, 'unit_name' => 'Strip', 'quantity' => 2],
                ['medicine_id' => $med->id, 'unit_name' => 'Tab', 'quantity' => 5],
            ],
        ])->assertSessionHas('success');

        $this->assertEquals(125, $med->fresh()->stock);
        $this->assertDatabaseHas('sales', [
            'customer_name' => 'Pelanggan Multi Satuan',
            'total_amount' => 83000,
            'change_amount' => 17000,
        ]);

        // Also perform manual stock out of 1 Strip (= 10 Tab) -> Remaining Stock = 115 Tab
        $this->actingAs($admin)->post("/medicines/{$med->id}/adjust-stock", [
            'type' => 'out',
            'quantity' => 1,
            'unit_name' => 'Strip',
            'notes' => 'Sampel pemeriksaan internal',
        ])->assertRedirect('/medicines');

        $this->assertEquals(115, $med->fresh()->stock);

        // Verify Outgoing Medicine Report aggregates exact Tab (5), Strip (3), Box (1)
        $reportRes = $this->actingAs($admin)->get('/reports/outgoing-medicines?period=monthly');
        $reportRes->assertOk();
        $props = $reportRes->viewData('page')['props'];

        $this->assertEquals(5, $props['summary']['total_tab']);
        $this->assertEquals(3, $props['summary']['total_strip']);
        $this->assertEquals(1, $props['summary']['total_box']);

        $breakdownRow = collect($props['medicineBreakdown'])->firstWhere('medicine_id', $med->id);
        $this->assertNotNull($breakdownRow);
        $this->assertEquals(5, $breakdownRow['qty_tab']);
        $this->assertEquals(3, $breakdownRow['qty_strip']);
        $this->assertEquals(1, $breakdownRow['qty_box']);
        $this->assertEquals(135, $breakdownRow['total_base_qty']);

        // Verify Profit & Loss COGS remains mathematically accurate (125 sold Tab * Rp 400 = Rp 50.000 COGS; Gross Profit = 83.000 - 50.000 = Rp 33.000)
        $plRes = $this->actingAs($admin)->get('/reports/profit-loss?period=monthly');
        $plRes->assertOk();
        $stmt = $plRes->viewData('page')['props']['statement'];
        $this->assertEquals(83000, $stmt['netSales']);
        $this->assertEquals(50000, $stmt['cogs']);
        $this->assertEquals(33000, $stmt['grossProfit']);

        // Exports work cleanly
        $this->actingAs($admin)->get('/reports/outgoing-medicines/export/pdf')->assertOk();
        $this->actingAs($admin)->get('/reports/outgoing-medicines/export/excel')->assertOk();
    }

    public function test_bugfix_updating_one_multi_unit_medicine_does_not_corrupt_other_medicines_and_empty_unit_price_falls_back(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $category = Category::create(['name' => 'Umum', 'slug' => 'umum']);

        // Medicine A: Tab (Rp 1.000), Strip (10, empty sell_price -> should fallback to 10.000, NOT 0)
        $this->actingAs($operator)->post('/medicines', [
            'code' => 'MED-A',
            'name' => 'Obat A Multi',
            'category_id' => $category->id,
            'unit' => 'Tab',
            'buy_price' => 500,
            'sell_price' => 1000,
            'stock' => 100,
            'min_stock' => 10,
            'unit_conversions' => [
                ['unit_name' => 'Strip', 'conversion_quantity' => 10, 'buy_price' => '', 'sell_price' => ''],
            ],
        ])->assertRedirect('/medicines');

        // Medicine B: Kaplet (Rp 2.500), Box (50, Rp 110.000)
        $this->actingAs($operator)->post('/medicines', [
            'code' => 'MED-B',
            'name' => 'Obat B Multi',
            'category_id' => $category->id,
            'unit' => 'Kaplet',
            'buy_price' => 1500,
            'sell_price' => 2500,
            'stock' => 100,
            'min_stock' => 10,
            'unit_conversions' => [
                ['unit_name' => 'Box', 'conversion_quantity' => 50, 'buy_price' => 70000, 'sell_price' => 110000],
            ],
        ])->assertRedirect('/medicines');

        $medA = Medicine::where('code', 'MED-A')->firstOrFail();
        $medB = Medicine::where('code', 'MED-B')->firstOrFail();

        // Verify empty string price fell back to 10 * 1000 = 10000 (not 0)
        $stripUnitA = collect($medA->resolveAvailableUnits())->firstWhere('unit_name', 'Strip');
        $this->assertEquals(10000.0, $stripUnitA['sell_price']);
        $this->assertEquals(5000.0, $stripUnitA['buy_price']);

        // Update Medicine A WITHOUT passing unit_conversions -> MUST NOT overwrite Medicine B's base unit!
        $this->actingAs($operator)->put("/medicines/{$medA->id}", [
            'code' => 'MED-A',
            'name' => 'Obat A Updated',
            'category_id' => $category->id,
            'unit' => 'Tab',
            'buy_price' => 600,
            'sell_price' => 1200,
            'min_stock' => 10,
        ])->assertRedirect('/medicines');

        $unitsB = $medB->fresh()->resolveAvailableUnits();
        $baseUnitB = collect($unitsB)->firstWhere('conversion_quantity', 1);
        $this->assertEquals('Kaplet', $baseUnitB['unit_name']);
        $this->assertEquals(2500.0, $baseUnitB['sell_price']);
    }

    public function test_bugfix_pos_rejects_cumulative_multi_unit_lines_exceeding_stock(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Analgesik', 'slug' => 'analgesik']);

        // Medicine has 110 Tab in stock
        $this->actingAs($admin)->post('/medicines', [
            'code' => 'MED-CUMUL',
            'name' => 'Obat Uji Kumulatif',
            'category_id' => $category->id,
            'unit' => 'Tab',
            'buy_price' => 500,
            'sell_price' => 1000,
            'stock' => 110,
            'min_stock' => 10,
            'expiry_date' => Carbon::today()->addYear()->toDateString(),
            'unit_conversions' => [
                ['unit_name' => 'Strip', 'conversion_quantity' => 10, 'buy_price' => 5000, 'sell_price' => 9500],
                ['unit_name' => 'Box', 'conversion_quantity' => 100, 'buy_price' => 50000, 'sell_price' => 90000],
            ],
        ]);

        $med = Medicine::where('code', 'MED-CUMUL')->firstOrFail();

        // Request 1 Box (100 Tab) + 2 Strip (20 Tab) = 120 Tab > 110 Tab -> MUST FAIL & rollback
        $res = $this->actingAs($kasir)->post('/pos', [
            'customer_name' => 'Uji Lebih Stok',
            'payment_method' => 'cash',
            'cash_paid' => 200000,
            'items' => [
                ['medicine_id' => $med->id, 'unit_name' => 'Box', 'quantity' => 1],
                ['medicine_id' => $med->id, 'unit_name' => 'Strip', 'quantity' => 2],
            ],
        ]);

        $res->assertSessionHas('error');
        $this->assertEquals(110, $med->fresh()->stock);
    }

    public function test_bugfix_cross_unit_partial_receiving_duplicate_invoice_medicine_delete_guard_and_finance_reconciliation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['name' => 'Vitamin', 'slug' => 'vitamin']);
        $supplier = Supplier::create(['code' => 'SUP-99', 'name' => 'PT PBF Nusantara']);

        $this->actingAs($admin)->post('/medicines', [
            'code' => 'VIT-C-100',
            'name' => 'Vitamin C Multi',
            'category_id' => $category->id,
            'unit' => 'Tab',
            'buy_price' => 500,
            'sell_price' => 1000,
            'stock' => 0,
            'min_stock' => 10,
            'unit_conversions' => [
                ['unit_name' => 'Strip', 'conversion_quantity' => 10, 'buy_price' => 5000, 'sell_price' => 9000],
                ['unit_name' => 'Box', 'conversion_quantity' => 100, 'buy_price' => 50000, 'sell_price' => 85000],
            ],
        ]);
        $med = Medicine::where('code', 'VIT-C-100')->firstOrFail();

        // Create SP ordering 2 Box (= 200 Tab)
        $this->actingAs($admin)->post('/procurement/orders', [
            'sp_type' => 'biasa',
            'sp_date' => Carbon::today()->toDateString(),
            'supplier_id' => $supplier->id,
            'items' => [
                ['medicine_id' => $med->id, 'unit_name' => 'Box', 'quantity_ordered' => 2, 'estimated_buy_price' => 50000],
            ],
        ])->assertSessionHas('success');

        $po = PurchaseOrder::firstOrFail();
        $poItem = $po->items()->first();

        // Medicine linked to SP cannot be deleted (returns friendly error, NOT 500 crash)
        $this->actingAs($admin)->delete("/medicines/{$med->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('medicines', ['id' => $med->id]);

        // Receive 15 Strip (= 150 Tab, which is 1.5 Box < 2 Box) -> SP status MUST be 'partial', NOT 'received'
        $this->actingAs($admin)->post('/procurement/receivings', [
            'purchase_order_id' => $po->id,
            'invoice_number' => 'FAK-UNIK-001',
            'receiving_date' => Carbon::today()->toDateString(),
            'payment_type' => 'credit',
            'due_date' => Carbon::today()->addDays(30)->toDateString(),
            'items' => [
                [
                    'purchase_order_item_id' => $poItem->id,
                    'medicine_id' => $med->id,
                    'unit_name' => 'Strip',
                    'quantity_received' => 15,
                    'buy_price' => 5000,
                    'batch_number' => 'B-VIT-01',
                    'expiry_date' => Carbon::today()->addYear()->toDateString(),
                ],
            ],
        ])->assertSessionHas('success');

        $this->assertEquals(150, $med->fresh()->stock);
        $this->assertEquals('partial', $po->fresh()->status);

        // Duplicate invoice number for same supplier MUST be rejected
        $this->actingAs($admin)->post('/procurement/receivings', [
            'purchase_order_id' => $po->id,
            'invoice_number' => 'FAK-UNIK-001',
            'receiving_date' => Carbon::today()->toDateString(),
            'payment_type' => 'credit',
            'due_date' => Carbon::today()->addDays(30)->toDateString(),
            'items' => [
                [
                    'purchase_order_item_id' => $poItem->id,
                    'medicine_id' => $med->id,
                    'unit_name' => 'Strip',
                    'quantity_received' => 5,
                    'buy_price' => 5000,
                    'batch_number' => 'B-VIT-02',
                    'expiry_date' => Carbon::today()->addYear()->toDateString(),
                ],
            ],
        ])->assertSessionHas('error');

        // Pay debt Rp 75.000 -> creates FinancialTransaction
        $receiving = PurchaseReceiving::where('invoice_number', 'FAK-UNIK-001')->firstOrFail();
        $this->actingAs($admin)->post("/debts/{$receiving->id}/pay", [
            'amount' => 75000,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_method' => 'transfer',
        ])->assertSessionHas('success');

        $this->assertEquals('paid', $receiving->fresh()->payment_status);
        $finTrx = FinancialTransaction::where('category', 'pembelian_obat')->latest('id')->firstOrFail();

        // Deleting that FinancialTransaction in Buku Kas MUST automatically revert receiving back to 'unpaid' & remaining_debt = 75000
        $this->actingAs($admin)->delete("/finance/{$finTrx->id}")->assertSessionHas('success');
        $this->assertEquals('unpaid', $receiving->fresh()->payment_status);
        $this->assertEquals(75000.0, (float) $receiving->fresh()->remaining_debt);
        $this->assertEquals(0.0, (float) $receiving->fresh()->paid_amount);
    }
}

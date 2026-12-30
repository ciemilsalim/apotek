<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Suppliers / Distributor (PBF)
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('npwp', 50)->nullable();
            $table->string('sia_pbf_number', 100)->nullable();
            $table->integer('default_term_days')->default(30);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // 2. Tahap 1: Surat Pesanan (SP) — OOT, Prekursor, Biasa
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('sp_number', 60)->unique();
            $table->date('sp_date');
            $table->string('sp_type', 30)->default('biasa'); // biasa, prekursor, oot
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('status', 30)->default('ordered'); // ordered, partial, received, cancelled
            $table->decimal('estimated_total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index(['sp_type', 'sp_date']);
            $table->index('status');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines');
            $table->string('unit_name', 50);
            $table->integer('conversion_quantity')->default(1);
            $table->integer('quantity_ordered');
            $table->integer('quantity_received')->default(0);
            $table->decimal('estimated_buy_price', 12, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        // 3. Tahap 2: Penerimaan Obat Masuk dari Distributor (Sesuai SP) & Faktur Hutang
        Schema::create('purchase_receivings', function (Blueprint $table) {
            $table->id();
            $table->string('receiving_number', 60)->unique();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('sp_type', 30)->default('biasa'); // biasa, prekursor, oot
            $table->string('invoice_number', 100);
            $table->date('receiving_date');
            $table->string('payment_type', 20)->default('credit'); // cash, credit
            $table->string('payment_method', 30)->default('transfer'); // cash, transfer, qris
            $table->date('due_date')->nullable();
            $table->string('payment_status', 20)->default('unpaid'); // unpaid, partial, paid
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('remaining_debt', 15, 2)->default(0);
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->constrained('users');
            $table->timestamps();

            $table->index(['sp_type', 'receiving_date']);
            $table->index(['payment_status', 'due_date']);
        });

        Schema::create('purchase_receiving_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receiving_id')->constrained('purchase_receivings')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines');
            $table->foreignId('batch_id')->nullable()->constrained('medicine_batches')->nullOnDelete();
            $table->string('batch_number', 100);
            $table->date('expiry_date');
            $table->string('unit_name', 50);
            $table->integer('conversion_quantity')->default(1);
            $table->integer('quantity_received');
            $table->integer('base_quantity');
            $table->decimal('buy_price', 12, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->timestamps();
        });

        // 4. Riwayat Pembayaran / Pelunasan Hutang Distributor (Sinkron ke Buku Kas)
        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_number', 60)->unique();
            $table->foreignId('purchase_receiving_id')->constrained('purchase_receivings')->cascadeOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 30)->default('transfer'); // cash, transfer, qris
            $table->string('reference_number', 100)->nullable();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('paid_by')->constrained('users');
            $table->timestamps();

            $table->index('payment_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::dropIfExists('purchase_receiving_items');
        Schema::dropIfExists('purchase_receivings');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('suppliers');
    }
};

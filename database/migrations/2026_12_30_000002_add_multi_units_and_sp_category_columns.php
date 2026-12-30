<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add SP Category classification to medicines (biasa, prekursor, oot)
        Schema::table('medicines', function (Blueprint $table) {
            $table->string('sp_category', 30)->default('biasa')->after('category_id');
            $table->index('sp_category');
        });

        // 2. Multi-unit packaging & per-unit pricing (Tab, Strip, Box, etc.)
        Schema::create('medicine_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->string('unit_name', 50);
            $table->integer('conversion_quantity')->default(1);
            $table->decimal('buy_price', 12, 2)->default(0);
            $table->decimal('sell_price', 12, 2)->default(0);
            $table->string('barcode', 60)->nullable();
            $table->boolean('is_base')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['medicine_id', 'unit_name']);
        });

        // 3. Additive multi-unit fields on sale_items
        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('sold_unit', 50)->nullable()->after('unit');
            $table->decimal('sold_quantity', 10, 2)->nullable()->after('sold_unit');
            $table->decimal('sold_unit_price', 12, 2)->nullable()->after('sold_quantity');
            $table->integer('conversion_quantity')->default(1)->after('sold_unit_price');
        });

        // 4. Additive multi-unit & source tracking fields on stock_adjustments
        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->string('unit_used', 50)->nullable()->after('quantity');
            $table->decimal('unit_quantity', 10, 2)->nullable()->after('unit_used');
            $table->integer('conversion_quantity')->default(1)->after('unit_quantity');
            $table->string('source_type', 40)->nullable()->after('notes');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
        });

        // 5. Additive multi-unit fields on prescription_item_medicines
        Schema::table('prescription_item_medicines', function (Blueprint $table) {
            $table->string('unit_used', 50)->nullable()->after('quantity');
            $table->integer('unit_quantity')->nullable()->after('unit_used');
            $table->integer('conversion_quantity')->default(1)->after('unit_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_item_medicines', function (Blueprint $table) {
            $table->dropColumn(['unit_used', 'unit_quantity', 'conversion_quantity']);
        });

        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->dropColumn(['unit_used', 'unit_quantity', 'conversion_quantity', 'source_type', 'source_id']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['sold_unit', 'sold_quantity', 'sold_unit_price', 'conversion_quantity']);
        });

        Schema::dropIfExists('medicine_units');

        Schema::table('medicines', function (Blueprint $table) {
            $table->dropIndex(['sp_category']);
            $table->dropColumn('sp_category');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            if (!Schema::hasColumn('inventories', 'batch_number')) {
                $table->string('batch_number', 64)->nullable()->after('product_id');
                $table->index(['product_id', 'batch_number'], 'inventories_product_batch_number_index');
            }

            if (!Schema::hasColumn('inventories', 'stock_in_date')) {
                $table->date('stock_in_date')->nullable()->after('remaining_stock');
                $table->index(['product_id', 'stock_in_date'], 'inventories_product_stock_in_date_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            if (Schema::hasColumn('inventories', 'batch_number')) {
                $table->dropIndex('inventories_product_batch_number_index');
                $table->dropColumn('batch_number');
            }

            if (Schema::hasColumn('inventories', 'stock_in_date')) {
                $table->dropIndex('inventories_product_stock_in_date_index');
                $table->dropColumn('stock_in_date');
            }
        });
    }
};

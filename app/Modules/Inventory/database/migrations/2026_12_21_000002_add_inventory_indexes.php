<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the inventory filters that run without a branch: global stock status (POS, dashboard,
 * labels, hallmark picker) and the product catalogue's status, metal and name lookups.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->index('status', 'inventory_items_status_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('status', 'products_status_index');
            $table->index('metal_type', 'products_metal_type_index');
            $table->index('name', 'products_name_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_name_index');
            $table->dropIndex('products_metal_type_index');
            $table->dropIndex('products_status_index');
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropIndex('inventory_items_status_index');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Covers MetalRate::latestRate(), which filters on metal, purity, status and branch and sorts by effective_at.
     */
    public function up(): void
    {
        Schema::table('metal_rates', function (Blueprint $table) {
            $table->index(['metal_type', 'purity', 'status', 'branch_id', 'effective_at'], 'metal_rates_latest_rate_index');
        });
    }

    public function down(): void
    {
        Schema::table('metal_rates', function (Blueprint $table) {
            $table->dropIndex('metal_rates_latest_rate_index');
        });
    }
};

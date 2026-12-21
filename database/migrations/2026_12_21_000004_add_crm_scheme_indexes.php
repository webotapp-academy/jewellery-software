<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the CRM and gold-scheme screens: customer dropdowns ordered by name, the tier filter,
 * the birthday/anniversary windows, active-scheme lookups and the per-scheme unpaid-installment check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->index('name');
            $table->index('group_tier');
            $table->index('dob');
            $table->index('anniversary');
        });

        Schema::table('gold_schemes', function (Blueprint $table) {
            $table->index('status');
        });

        Schema::table('scheme_installments', function (Blueprint $table) {
            $table->index(['gold_scheme_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('scheme_installments', function (Blueprint $table) {
            $table->dropIndex(['gold_scheme_id', 'status']);
        });

        Schema::table('gold_schemes', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropIndex(['group_tier']);
            $table->dropIndex(['dob']);
            $table->dropIndex(['anniversary']);
        });
    }
};

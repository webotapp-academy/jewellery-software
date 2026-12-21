<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the billing filters that run without a branch: invoice status and date (dashboard, finance,
 * reports), purity/metal group-bys on invoice lines, the POS "approved, not yet adjusted" old-gold list,
 * and the newest-first returns list.
 *
 * invoices.customer_id and salesperson_id are only indexed where the driver does not already index
 * foreign keys (MySQL does; SQLite does not).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->index('status');
            $table->index('billed_at');

            if (! $this->driverIndexesForeignKeys()) {
                $table->index('customer_id');
                $table->index('salesperson_id');
            }
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->index(['metal_type', 'purity']);
        });

        Schema::table('old_gold_purchases', function (Blueprint $table) {
            $table->index(['status', 'invoice_id']);
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('old_gold_purchases', function (Blueprint $table) {
            $table->dropIndex(['status', 'invoice_id']);
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropIndex(['metal_type', 'purity']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (! $this->driverIndexesForeignKeys()) {
                $table->dropIndex(['salesperson_id']);
                $table->dropIndex(['customer_id']);
            }

            $table->dropIndex(['billed_at']);
            $table->dropIndex(['status']);
        });
    }

    private function driverIndexesForeignKeys(): bool
    {
        return in_array(DB::connection($this->getConnection())->getDriverName(), ['mysql', 'mariadb'], true);
    }
};

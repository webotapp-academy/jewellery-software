<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the purchase and finance filters and sorts: purchase bill status, branch and date
 * (dashboard payables, branch filters) and the voucher and expense date ordering on /finance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->index('status');
            $table->index('branch_id');
            $table->index('bill_date');
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->index('voucher_date');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->index('expense_date');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['expense_date']);
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropIndex(['voucher_date']);
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropIndex(['bill_date']);
            $table->dropIndex(['branch_id']);
            $table->dropIndex(['status']);
        });
    }
};

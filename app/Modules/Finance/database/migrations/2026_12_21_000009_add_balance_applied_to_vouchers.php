<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records whether a voucher changed account balances when it was posted, so deleting it reverses
 * exactly that. Vouchers posted before this column existed moved balances only for receipts and
 * payments; contra and journal vouchers were records only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->boolean('balance_applied')->default(false)->after('amount');
        });

        DB::table('vouchers')->whereIn('type', ['receipt', 'payment'])->update(['balance_applied' => true]);
    }

    public function down(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropColumn('balance_applied');
        });
    }
};

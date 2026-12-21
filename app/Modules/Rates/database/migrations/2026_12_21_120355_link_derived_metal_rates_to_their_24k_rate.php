<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links each purity auto-calculated from a 24K rate to that rate, so deleting the 24K entry takes its
     * derived purities with it instead of leaving them priced off a rate that no longer exists.
     *
     * Existing derived rows carry the note PublishMetalRate wrote and were created in the same insert as
     * their 24K rate: same branch, effective time, author and created_at.
     */
    public function up(): void
    {
        Schema::table('metal_rates', function (Blueprint $table) {
            $table->foreignId('derived_from_id')->nullable()->after('id')->constrained('metal_rates')->cascadeOnDelete();
        });

        $derivedRates = DB::table('metal_rates')
            ->where('metal_type', 'Gold')
            ->where('purity', '!=', '24K')
            ->where('notes', 'Auto-calculated from 24K rate')
            ->get(['id', 'branch_id', 'effective_at', 'created_by', 'created_at']);

        foreach ($derivedRates as $derived) {
            $baseId = DB::table('metal_rates')
                ->where('metal_type', 'Gold')
                ->where('purity', '24K')
                ->where('branch_id', $derived->branch_id)
                ->where('effective_at', $derived->effective_at)
                ->where('created_by', $derived->created_by)
                ->where('created_at', $derived->created_at)
                ->value('id');

            if ($baseId !== null) {
                DB::table('metal_rates')->where('id', $derived->id)->update(['derived_from_id' => $baseId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('metal_rates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('derived_from_id');
        });
    }
};

<?php

use App\Modules\Crm\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Brings phones saved before normalisation (for example "+91 98765 43210") to the stored form new
 * registrations use, so the unique check on customers.phone catches the same mobile typed differently.
 * A row whose normalised number already belongs to another customer is left as it is for a manual merge.
 */
return new class extends Migration
{
    public function up(): void
    {
        $skippedCollisions = 0;

        foreach (DB::table('customers')->select('id', 'phone')->lazyById() as $row) {
            $normalised = PhoneNumber::normalise((string) $row->phone);

            if ($normalised === $row->phone) {
                continue;
            }

            if (DB::table('customers')->where('phone', $normalised)->exists()) {
                $skippedCollisions++;

                continue;
            }

            DB::table('customers')->where('id', $row->id)->update(['phone' => $normalised]);
        }

        if ($skippedCollisions > 0) {
            Log::warning('Customer phone backfill skipped rows whose normalised number already belongs to another customer; merge them by hand.', [
                'skipped' => $skippedCollisions,
            ]);
        }
    }

    /**
     * Does nothing: the phones as originally typed were not kept, so the normalisation can't be undone.
     */
    public function down(): void
    {
        //
    }
};

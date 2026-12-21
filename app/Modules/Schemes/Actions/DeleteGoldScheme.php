<?php

namespace App\Modules\Schemes\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Schemes\Models\SchemeInstallment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a scheme and its schedule, but never once money has been collected on it: paid
 * installments are the customer's savings record.
 */
class DeleteGoldScheme
{
    /**
     * @throws ValidationException
     */
    public function handle(GoldScheme $scheme): void
    {
        DB::transaction(function () use ($scheme): void {
            $locked = GoldScheme::query()->lockForUpdate()->findOrFail($scheme->id);

            $paidCount = SchemeInstallment::query()
                ->where('gold_scheme_id', $locked->id)
                ->where('status', 'paid')
                ->count();

            if ($paidCount > 0 || (float) $locked->total_paid > 0) {
                DeleteGuard::refuse("Can't delete scheme {$locked->scheme_no}: {$paidCount} installment(s) have been paid.");
            }

            $locked->installments()->delete();
            $locked->delete();

            AuditService::log('GoldScheme', 'delete', "Deleted scheme {$locked->scheme_no}");
        });
    }
}

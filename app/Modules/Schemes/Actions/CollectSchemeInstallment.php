<?php

namespace App\Modules\Schemes\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Schemes\Models\SchemeInstallment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Collects one installment. The scheme and the installment are locked and re-read, so a double
 * click or two counters can't collect the same installment twice or add to total_paid twice.
 * Installments are collected in order, only while the scheme is active.
 */
class CollectSchemeInstallment
{
    /**
     * @throws ValidationException
     */
    public function handle(SchemeInstallment $installment, string $method): SchemeInstallment
    {
        return DB::transaction(function () use ($installment, $method): SchemeInstallment {
            $scheme = GoldScheme::query()->lockForUpdate()->findOrFail($installment->gold_scheme_id);
            $locked = SchemeInstallment::query()->lockForUpdate()->findOrFail($installment->id);

            if ($locked->status === 'paid') {
                $this->refuse("Installment #{$locked->installment_no} of {$scheme->scheme_no} is already paid.");
            }

            if ($scheme->status !== 'active') {
                $this->refuse("Scheme {$scheme->scheme_no} is {$scheme->status}; it can't take payments.");
            }

            $earlierUnpaid = SchemeInstallment::query()
                ->where('gold_scheme_id', $scheme->id)
                ->where('installment_no', '<', $locked->installment_no)
                ->where('status', '!=', 'paid')
                ->orderBy('installment_no')
                ->value('installment_no');

            if ($earlierUnpaid !== null) {
                $this->refuse("Collect installment #{$earlierUnpaid} of {$scheme->scheme_no} first; installments are paid in order.");
            }

            $locked->update([
                'paid_date' => now(),
                'method' => $method,
                'receipt_no' => 'SCH-RCP-'.strtoupper(Str::random(8)),
                'status' => 'paid',
            ]);

            $scheme->increment('total_paid', $locked->amount);

            $hasUnpaid = SchemeInstallment::query()
                ->where('gold_scheme_id', $scheme->id)
                ->where('status', '!=', 'paid')
                ->exists();

            if (! $hasUnpaid) {
                $scheme->update(['status' => 'matured']);
            }

            AuditService::log('GoldScheme', 'collect_installment', sprintf(
                'Collected installment #%d of %s, %s by %s%s',
                $locked->installment_no,
                $scheme->scheme_no,
                CurrencyFormatter::inr((float) $locked->amount, 2),
                $locked->method,
                $hasUnpaid ? '' : '; scheme matured',
            ), $locked);

            return $locked;
        });
    }

    /**
     * @throws ValidationException
     */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['installment' => $message]);
    }
}

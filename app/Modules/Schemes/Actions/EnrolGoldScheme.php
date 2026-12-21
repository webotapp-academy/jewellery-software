<?php

namespace App\Modules\Schemes\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Crm\Models\Customer;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Schemes\Models\SchemeInstallment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Enrols a customer and writes the full installment schedule in one transaction, so a failure
 * never leaves a scheme with part of its schedule.
 */
class EnrolGoldScheme
{
    /**
     * @param  array{branch_id: int|numeric-string, customer_id: int|numeric-string, scheme_name: string, monthly_amount: numeric-string|int|float, duration_months: int|numeric-string, bonus_amount?: numeric-string|int|float|null, start_date: string}  $data
     *
     * @throws ValidationException when the customer already has an active enrolment in this scheme
     */
    public function handle(array $data): GoldScheme
    {
        return DB::transaction(function () use ($data): GoldScheme {
            $customer = Customer::query()->lockForUpdate()->findOrFail($data['customer_id']);

            $alreadyEnrolled = GoldScheme::query()
                ->where('customer_id', $customer->id)
                ->where('scheme_name', $data['scheme_name'])
                ->where('status', 'active')
                ->value('scheme_no');

            if ($alreadyEnrolled) {
                throw ValidationException::withMessages([
                    'customer_id' => "{$customer->name} already has an active {$data['scheme_name']} enrolment ({$alreadyEnrolled}).",
                ]);
            }

            $start = Carbon::parse($data['start_date'])->startOfDay();
            $months = (int) $data['duration_months'];

            $scheme = UniqueCode::create(fn (): GoldScheme => GoldScheme::create([
                'scheme_no' => 'SCH-'.strtoupper(Str::random(6)),
                'branch_id' => $data['branch_id'],
                'customer_id' => $customer->id,
                'scheme_name' => $data['scheme_name'],
                'monthly_amount' => $data['monthly_amount'],
                'duration_months' => $months,
                'bonus_amount' => $data['bonus_amount'] ?? 0,
                'start_date' => $start,
                'maturity_date' => $start->copy()->addMonthsNoOverflow($months),
                'total_paid' => 0,
                'status' => 'active',
            ]));

            for ($number = 1; $number <= $months; $number++) {
                SchemeInstallment::create([
                    'gold_scheme_id' => $scheme->id,
                    'installment_no' => $number,
                    'amount' => $data['monthly_amount'],
                    'due_date' => $start->copy()->addMonthsNoOverflow($number - 1),
                    'status' => 'pending',
                ]);
            }

            AuditService::log('GoldScheme', 'create', "Enrolled {$customer->name} ({$customer->customer_code}) in {$scheme->scheme_name}, {$scheme->scheme_no}: {$months} installments", $scheme);

            return $scheme;
        });
    }
}

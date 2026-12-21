<?php

namespace App\Modules\Crm\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\LoyaltyTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Earns, redeems or corrects loyalty points. The customer row is locked so two redemptions at
 * once can't both pass the balance check, and the balance never goes below zero.
 */
class AdjustLoyaltyPoints
{
    /**
     * @param  array{type: 'earn'|'redeem'|'adjust', points: int|numeric-string, description: string}  $data
     *
     * @throws ValidationException
     */
    public function handle(Customer $customer, array $data): LoyaltyTransaction
    {
        return DB::transaction(function () use ($customer, $data): LoyaltyTransaction {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $points = (int) $data['points'];
            $change = $data['type'] === 'redeem' ? -$points : $points;
            $newBalance = $locked->loyalty_points + $change;

            if ($newBalance < 0) {
                throw ValidationException::withMessages([
                    'points' => $data['type'] === 'redeem'
                        ? "Insufficient loyalty points: {$locked->name} has {$locked->loyalty_points}."
                        : "A correction of {$points} would take {$locked->name} below zero; they have {$locked->loyalty_points}.",
                ]);
            }

            $locked->update(['loyalty_points' => $newBalance]);

            $transaction = LoyaltyTransaction::create([
                'customer_id' => $locked->id,
                'points' => $points,
                'type' => $data['type'],
                'description' => $data['description'],
            ]);

            AuditService::log('CRM', 'loyalty_'.$data['type'], sprintf(
                'Loyalty %s of %+d points for %s (%s), balance %d',
                $data['type'],
                $change,
                $locked->name,
                $locked->customer_code,
                $newBalance,
            ), $transaction);

            return $transaction;
        });
    }
}

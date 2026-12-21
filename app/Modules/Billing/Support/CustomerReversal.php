<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\LoyaltyTransaction;

/**
 * Takes back what checkout added to the customer when a sale is undone (cancel, approved return): the
 * invoice's unpaid balance and the loyalty points it earned.
 *
 * Neither goes below zero (points may have been redeemed since); the points actually taken back are
 * recorded. Call inside a transaction, before the invoice's balance_due is cleared, and only once per
 * invoice: cancel and return each refuse an invoice the other has already undone.
 */
class CustomerReversal
{
    /**
     * @param  'cancelled'|'returned'  $reason  how the sale was undone, for the loyalty entry's description
     * @return int loyalty points taken back
     */
    public static function reverse(Invoice $invoice, string $reason): int
    {
        if ($invoice->customer_id === null) {
            return 0;
        }

        $customer = Customer::lockForUpdate()->find($invoice->customer_id);

        if ($customer === null) {
            return 0;
        }

        $outstanding = (float) $customer->outstanding_balance;
        $customer->outstanding_balance = max(0, round($outstanding - (float) $invoice->balance_due, 2));

        $earned = (int) LoyaltyTransaction::where('customer_id', $customer->id)
            ->where('reference', $invoice->invoice_no)
            ->sum('points');
        $reversed = max(0, min($earned, (int) $customer->loyalty_points));
        $customer->loyalty_points = (int) $customer->loyalty_points - $reversed;
        $customer->save();

        if ($reversed > 0) {
            LoyaltyTransaction::create([
                'customer_id' => $customer->id,
                'points' => -$reversed,
                'type' => 'adjust',
                'reference' => $invoice->invoice_no,
                'description' => "Reversed: invoice {$invoice->invoice_no} {$reason}",
            ]);
        }

        return $reversed;
    }
}

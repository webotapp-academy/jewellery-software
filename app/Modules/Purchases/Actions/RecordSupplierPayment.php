<?php

namespace App\Modules\Purchases\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordSupplierPayment
{
    /**
     * Pays part or all of what is still due on a purchase bill. The bill row is locked first, so two
     * payments submitted together are applied one after the other and the second sees the first.
     *
     * @param  array{purchase_invoice_id: int|string, amount: float|string, method: string, reference_no?: ?string, payment_date: string}  $data
     *
     * @throws ValidationException when the bill is closed, already paid, or the amount exceeds the due
     */
    public function handle(array $data): SupplierPayment
    {
        $amount = round((float) $data['amount'], 2);

        return DB::transaction(function () use ($data, $amount): SupplierPayment {
            $invoice = PurchaseInvoice::whereKey($data['purchase_invoice_id'])->lockForUpdate()->first();

            if ($invoice === null) {
                throw ValidationException::withMessages(['purchase_invoice_id' => 'This purchase bill no longer exists.']);
            }

            if (in_array($invoice->status, PurchaseInvoice::CLOSED_STATUSES, true)) {
                throw ValidationException::withMessages(['purchase_invoice_id' => "Purchase bill {$invoice->bill_no} is {$invoice->status} and can't take a payment."]);
            }

            $due = $invoice->amountDue();

            if ($due <= 0) {
                throw ValidationException::withMessages(['amount' => "Purchase bill {$invoice->bill_no} is already fully paid."]);
            }

            if ($amount > $due) {
                throw ValidationException::withMessages(['amount' => 'The payment of '.CurrencyFormatter::inr($amount, 2).' is more than the '.CurrencyFormatter::inr($due, 2)." still due on bill {$invoice->bill_no}."]);
            }

            $payment = SupplierPayment::create([
                'supplier_id' => $invoice->supplier_id,
                'purchase_invoice_id' => $invoice->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference_no' => $data['reference_no'] ?? null,
                'payment_date' => $data['payment_date'],
            ]);

            $paid = round((float) $invoice->paid_amount + $amount, 2);
            $invoice->update([
                'paid_amount' => $paid,
                'status' => PurchaseInvoice::statusFor($paid, (float) $invoice->total_amount),
            ]);

            AuditService::log('Purchases', 'pay', 'Paid '.CurrencyFormatter::inr($amount, 2)." on purchase bill {$invoice->bill_no} by {$data['method']}", $payment);

            return $payment;
        });
    }
}

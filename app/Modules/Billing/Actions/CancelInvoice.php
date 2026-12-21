<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceModification;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Billing\Support\CustomerReversal;
use App\Modules\Billing\Support\SoldPieces;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a sale once: puts its pieces back in stock, takes its unpaid balance off the customer's
 * outstanding, takes back the loyalty points it earned and frees its old-gold receipt.
 *
 * Money already received is not refunded here; the cancellation note records the amount to settle.
 */
class CancelInvoice
{
    /**
     * @return list<string> item codes restored to stock
     *
     * @throws ValidationException when the invoice can't be cancelled (key "cancel")
     */
    public function handle(Invoice $invoice, ?string $reason, User $user): array
    {
        return DB::transaction(function () use ($invoice, $reason, $user): array {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $this->ensureCancellable($invoice);

            $restored = SoldPieces::restore($invoice, 'sale_cancelled', "Invoice {$invoice->invoice_no} cancelled", $user);
            $pointsReversed = CustomerReversal::reverse($invoice, 'cancelled');
            $receipts = $invoice->oldGoldPurchases()->lockForUpdate()->get();
            $invoice->oldGoldPurchases()->update(['invoice_id' => null]);

            $balanceDue = (float) $invoice->balance_due;
            $invoice->update(['status' => 'cancelled', 'balance_due' => 0]);

            InvoiceModification::create([
                'invoice_id' => $invoice->id,
                'user_id' => $user->id,
                'action' => 'cancelled',
                'details' => trim(($reason ?: 'Cancelled by user').' | Paid '.number_format((float) $invoice->paid_amount, 2, '.', '')
                    .', balance written off '.number_format($balanceDue, 2, '.', '')
                    .', loyalty reversed '.$pointsReversed
                    .', pieces restored: '.($restored === [] ? 'none' : implode(', ', $restored))),
            ]);

            AuditService::log('POS', 'cancel', "Cancelled invoice {$invoice->invoice_no}", $invoice, array_filter([
                'restored_pieces' => $restored,
                'loyalty_reversed' => $pointsReversed,
                'balance_written_off' => $balanceDue,
                'old_gold_released' => $receipts->pluck('receipt_no')->all(),
            ]));

            return $restored;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureCancellable(Invoice $invoice): void
    {
        $refusal = match (true) {
            $invoice->invoice_type === 'estimate' => "{$invoice->invoice_no} is an estimate. Estimates aren't cancelled; delete it instead.",
            $invoice->status === 'cancelled' => "{$invoice->invoice_no} is already cancelled.",
            $invoice->status === 'returned' => "{$invoice->invoice_no} has been returned, so it can't be cancelled.",
            SalesReturn::where('invoice_id', $invoice->id)->where('status', 'pending_approval')->exists() => "{$invoice->invoice_no} has a sales return waiting for approval. Decide or delete the return first.",
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['cancel' => $refusal]);
        }
    }
}

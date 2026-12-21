<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an estimate or a cancelled invoice. A live sale must be cancelled first, so its stock, balance
 * and loyalty are reversed before the record goes. Nothing is restored here: estimates never sold
 * anything and cancelling already put the pieces back.
 */
class DeleteInvoice
{
    /**
     * @throws ValidationException (key "delete")
     */
    public function handle(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isDeletable()) {
                DeleteGuard::refuse("Can't delete {$invoice->invoice_no}: only estimates and cancelled invoices can be deleted. Cancel it first.");
            }

            DeleteGuard::ensureUnused($invoice, $invoice->invoice_no, ['salesReturns' => 'sales return(s)']);

            $invoice->oldGoldPurchases()->update(['invoice_id' => null]);
            $invoice->items()->delete();
            $invoice->payments()->delete();
            $invoice->modifications()->delete();
            $invoice->delete();

            AuditService::log('POS', 'delete_invoice', "Deleted {$invoice->invoice_type} {$invoice->invoice_no}");
        });
    }
}

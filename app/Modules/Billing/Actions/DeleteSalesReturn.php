<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a pending or rejected sales return. An approved return already marked the invoice returned and
 * put pieces back in stock, so it stays. Deleting a pending return withdraws its approval request.
 */
class DeleteSalesReturn
{
    /**
     * @throws ValidationException (key "delete")
     */
    public function handle(SalesReturn $salesReturn): void
    {
        DB::transaction(function () use ($salesReturn): void {
            $salesReturn = SalesReturn::lockForUpdate()->findOrFail($salesReturn->id);

            if (! $salesReturn->isDeletable()) {
                DeleteGuard::refuse("Can't delete {$salesReturn->return_no}: it's ".str_replace('_', ' ', $salesReturn->status).' and its pieces are back in stock. Only pending or rejected returns can be deleted.');
            }

            ApprovalRequest::whereMorphedTo('subject', SalesReturn::class)
                ->where('subject_id', $salesReturn->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'decision_notes' => 'Withdrawn: the sales return was deleted.',
                    'decided_at' => now(),
                ]);

            $salesReturn->delete();

            AuditService::log('SalesReturn', 'delete', "Deleted {$salesReturn->status} return {$salesReturn->return_no}");
        });
    }
}

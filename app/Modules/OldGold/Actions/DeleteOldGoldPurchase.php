<?php

namespace App\Modules\OldGold\Actions;

use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an old-gold receipt the shop never accepted (pending approval or rejected) and that no bill
 * uses. Approved, refined and melted receipts are custody records and stay. Deleting a pending receipt
 * withdraws its approval request.
 */
class DeleteOldGoldPurchase
{
    /**
     * @throws ValidationException (key "delete")
     */
    public function handle(OldGoldPurchase $record): void
    {
        DB::transaction(function () use ($record): void {
            $record = OldGoldPurchase::lockForUpdate()->findOrFail($record->id);

            if (! $record->isDeletable()) {
                DeleteGuard::refuse(match (true) {
                    $record->invoice_id !== null => "Can't delete {$record->receipt_no}: it is adjusted on an invoice. Cancel that invoice first.",
                    $record->status === 'approved' => "Can't delete {$record->receipt_no}: it is approved, so it is the custody record of gold the shop holds.",
                    default => "Can't delete {$record->receipt_no}: the gold has gone to ".($record->refinery_name ?: 'the refinery').' and the receipt is its custody record.',
                });
            }

            ApprovalRequest::whereMorphedTo('subject', OldGoldPurchase::class)
                ->where('subject_id', $record->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'decision_notes' => 'Withdrawn: the old gold receipt was deleted.',
                    'decided_at' => now(),
                ]);

            $record->delete();

            AuditService::log('OldGold', 'delete', "Deleted old gold purchase {$record->receipt_no}");
        });
    }
}

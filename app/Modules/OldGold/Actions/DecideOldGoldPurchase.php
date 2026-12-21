<?php

namespace App\Modules\OldGold\Actions;

use App\Modules\Core\Contracts\DecidesApproval;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies a manager's decision on a pending old-gold receipt. Approved receipts can be adjusted at POS or
 * sent to the refinery; rejected ones can't.
 *
 * The Admin approvals screen marks the ApprovalRequest itself decided, in the same transaction.
 */
class DecideOldGoldPurchase implements DecidesApproval
{
    /**
     * @throws ValidationException (key "approval") when the receipt can no longer take this decision
     */
    public function decide(ApprovalRequest $request, bool $approved, User $decidedBy): void
    {
        DB::transaction(function () use ($request, $approved, $decidedBy): void {
            $record = OldGoldPurchase::lockForUpdate()->find($request->subject_id);

            if ($record === null) {
                throw ValidationException::withMessages(['approval' => 'The old gold receipt for this request no longer exists.']);
            }

            if ($record->status !== 'pending_approval') {
                throw ValidationException::withMessages(['approval' => "Old gold receipt {$record->receipt_no} is already ".str_replace('_', ' ', $record->status).'.']);
            }

            $record->update($approved
                ? ['status' => 'approved', 'approved_by' => $decidedBy->id]
                : ['status' => 'rejected']);

            AuditService::log('OldGold', $approved ? 'approve' : 'reject', ($approved ? 'Approved' : 'Rejected')." old gold receipt {$record->receipt_no}", $record);
        });
    }
}

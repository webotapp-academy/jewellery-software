<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Billing\Support\CustomerReversal;
use App\Modules\Billing\Support\SoldPieces;
use App\Modules\Core\Contracts\DecidesApproval;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies a manager's decision on a pending sales return. Approving marks the invoice returned, puts its
 * pieces back into stock and takes its unpaid balance and earned loyalty points off the customer, as a
 * cancel would; rejecting only marks the return rejected.
 *
 * The Admin approvals screen marks the ApprovalRequest itself decided, in the same transaction.
 */
class DecideSalesReturn implements DecidesApproval
{
    /**
     * @throws ValidationException (key "approval") when the return can no longer take this decision
     */
    public function decide(ApprovalRequest $request, bool $approved, User $decidedBy): void
    {
        DB::transaction(function () use ($request, $approved, $decidedBy): void {
            $return = SalesReturn::lockForUpdate()->find($request->subject_id);

            if ($return === null) {
                throw ValidationException::withMessages(['approval' => 'The sales return for this request no longer exists.']);
            }

            if ($return->status !== 'pending_approval') {
                throw ValidationException::withMessages(['approval' => "Sales return {$return->return_no} is already ".str_replace('_', ' ', $return->status).'.']);
            }

            if ($approved) {
                $this->approve($return, $decidedBy);

                return;
            }

            $return->update(['status' => 'rejected']);
            AuditService::log('SalesReturn', 'reject', "Rejected sales return {$return->return_no}", $return);
        });
    }

    /**
     * Approves a return (pending, or just created by an approver). Call inside a transaction.
     *
     * @return list<string> item codes restored to stock
     *
     * @throws ValidationException when the invoice was cancelled or returned in the meantime
     */
    public function approve(SalesReturn $return, User $approvedBy): array
    {
        $invoice = Invoice::lockForUpdate()->findOrFail($return->invoice_id);

        $refusal = match (true) {
            $invoice->invoice_type === 'estimate' => "{$invoice->invoice_no} is an estimate; nothing was sold to return.",
            $invoice->status === 'cancelled' => "{$invoice->invoice_no} was cancelled, so it can't be returned. Reject this return.",
            $invoice->status === 'returned' => "{$invoice->invoice_no} has already been returned.",
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['approval' => $refusal]);
        }

        $return->update(['status' => 'approved', 'approved_by' => $approvedBy->id]);
        $restored = SoldPieces::restore($invoice, 'return_in', "Returned on {$return->return_no}", $approvedBy);
        $pointsReversed = CustomerReversal::reverse($invoice, 'returned');
        $balanceDue = (float) $invoice->balance_due;
        $invoice->update(['status' => 'returned', 'balance_due' => 0]);

        AuditService::log('SalesReturn', 'approve', "Approved sales return {$return->return_no} on {$invoice->invoice_no}", $return, array_filter([
            'restored_pieces' => $restored,
            'loyalty_reversed' => $pointsReversed,
            'balance_written_off' => $balanceDue,
        ]));

        return $restored;
    }
}

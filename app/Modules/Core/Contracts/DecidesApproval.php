<?php

namespace App\Modules\Core\Contracts;

use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Applies a manager's decision on an ApprovalRequest to its subject (the rate, return or old-gold
 * receipt it is about). The Admin approvals screen looks the implementation up by the request's
 * subject_type and calls it inside the same transaction that marks the request decided.
 *
 * Implementations: Rates\Actions\DecideRateApproval (MetalRate),
 * Billing\Actions\DecideSalesReturn (SalesReturn), OldGold\Actions\DecideOldGoldPurchase (OldGoldPurchase).
 */
interface DecidesApproval
{
    /**
     * @throws ValidationException when the subject can no longer take this decision
     */
    public function decide(ApprovalRequest $request, bool $approved, User $decidedBy): void;
}

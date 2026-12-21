<?php

namespace App\Modules\Admin\Actions;

use App\Modules\Billing\Actions\DecideSalesReturn;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Contracts\DecidesApproval;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\OldGold\Actions\DecideOldGoldPurchase;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Rates\Actions\DecideRateApproval;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves or rejects a pending ApprovalRequest and applies the decision to its subject (the rate, sales
 * return or old-gold receipt) in the same transaction, so either both change or neither does.
 *
 * A request can be decided once. Nobody may approve a request they raised; withdrawing (rejecting) one's
 * own request is allowed. A request the system raised (payload raised_by_system, e.g. a scheduled rate sync)
 * only carries an admin's name as requester, so that admin may approve it. Requests with no subject, or a subject type not listed here (e.g. a discount
 * request), change only the request row.
 */
class ApplyApprovalDecision
{
    /**
     * Subject model => the domain action that applies the decision to it.
     *
     * @var array<class-string, class-string<DecidesApproval>>
     */
    public const DECIDERS = [
        MetalRate::class => DecideRateApproval::class,
        SalesReturn::class => DecideSalesReturn::class,
        OldGoldPurchase::class => DecideOldGoldPurchase::class,
    ];

    /**
     * @return array{request: ApprovalRequest, applied_to_subject: bool}
     *
     * @throws ValidationException when the request is already decided, is the approver's own, or the subject refuses
     */
    public function handle(ApprovalRequest $approval, bool $approved, ?string $notes, User $decidedBy): array
    {
        return DB::transaction(function () use ($approval, $approved, $notes, $decidedBy): array {
            $approval = ApprovalRequest::query()->lockForUpdate()->findOrFail($approval->id);

            if (! $approval->isPending()) {
                throw ValidationException::withMessages([
                    'approval' => "Request #{$approval->id} has already been {$approval->status}; a decision can't be changed.",
                ]);
            }

            if ($approved && ! ($approval->payload['raised_by_system'] ?? false) && (int) $approval->requested_by === $decidedBy->id) {
                throw ValidationException::withMessages([
                    'approval' => "You can't approve request #{$approval->id} because you raised it. Ask another manager or the admin to approve it.",
                ]);
            }

            $deciderClass = self::DECIDERS[Relation::getMorphedModel($approval->subject_type ?? '') ?? ''] ?? null;
            $decider = $deciderClass !== null ? app($deciderClass) : null;

            $decider?->decide($approval, $approved, $decidedBy);

            $status = $approved ? 'approved' : 'rejected';

            $approval->update([
                'status' => $status,
                'approved_by' => $decidedBy->id,
                'decision_notes' => $notes,
                'decided_at' => now(),
            ]);

            AuditService::log('Approvals', $status, "Approval #{$approval->id} ({$approval->type}) {$status}", $approval, array_filter([
                'subject_type' => $approval->subject_type,
                'subject_id' => $approval->subject_id,
                'applied_to_subject' => $decider !== null,
            ], fn (mixed $value): bool => $value !== null));

            return [
                'request' => $approval,
                'applied_to_subject' => $decider !== null,
            ];
        });
    }
}

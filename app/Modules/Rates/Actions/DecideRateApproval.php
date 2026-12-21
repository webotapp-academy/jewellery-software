<?php

namespace App\Modules\Rates\Actions;

use App\Modules\Core\Contracts\DecidesApproval;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies an approve/reject decision to a pending rate and to the rates linked to it in the request's
 * payload (the purities auto-calculated from the same 24K entry, or the other rates held back by the
 * same live sync). Only rates that are still pending change; one decided on its own is left alone.
 *
 * Nobody may approve a rate they entered themselves. Rejecting (withdrawing) one's own entry is allowed.
 */
class DecideRateApproval implements DecidesApproval
{
    /**
     * Called by the approvals screen inside the transaction that marks the request decided.
     *
     * @throws ValidationException
     */
    public function decide(ApprovalRequest $request, bool $approved, User $decidedBy): void
    {
        $rate = MetalRate::query()->lockForUpdate()->find($request->subject_id);

        if (! $rate) {
            throw ValidationException::withMessages([
                'approval' => 'The rate this request is about has been deleted, so there is nothing to approve.',
            ]);
        }

        $linkedIds = array_values(array_filter(
            (array) ($request->payload['linked_rate_ids'] ?? []),
            fn (mixed $id): bool => is_numeric($id) && (int) $id !== $rate->id,
        ));

        $this->decideRate($rate, $approved, $decidedBy, array_map('intval', $linkedIds));
    }

    /**
     * @param  list<int>  $linkedIds  other rates decided together with this one (only those still pending change)
     *
     * @throws ValidationException
     */
    public function decideRate(MetalRate $rate, bool $approved, User $decidedBy, array $linkedIds = []): void
    {
        DB::transaction(function () use ($rate, $approved, $decidedBy, $linkedIds): void {
            $rate = MetalRate::query()->lockForUpdate()->findOrFail($rate->id);
            $label = "{$rate->metal_type} {$rate->purity} rate";

            if ($rate->status !== 'pending') {
                throw ValidationException::withMessages([
                    'approval' => "This {$label} has already been {$rate->status}; it can't be decided again.",
                ]);
            }

            if ($approved && $rate->created_by !== null && (int) $rate->created_by === $decidedBy->id) {
                throw ValidationException::withMessages([
                    'approval' => "You can't approve a {$label} you entered yourself. Ask another manager or the admin to approve it.",
                ]);
            }

            $linked = $linkedIds === []
                ? collect()
                : MetalRate::query()->lockForUpdate()->whereKey($linkedIds)->where('status', 'pending')->get();

            $decision = $approved
                ? ['status' => 'approved', 'approved_by' => $decidedBy->id]
                : ['status' => 'rejected', 'approved_by' => null];

            $rate->update($decision);
            $linked->each(fn (MetalRate $linkedRate) => $linkedRate->update($decision));

            $alsoNote = $linked->isEmpty() ? '' : " and {$linked->count()} linked rate(s)";

            AuditService::log(
                'MetalRates',
                $approved ? 'approve' : 'reject',
                ($approved ? 'Approved' : 'Rejected')." {$label} ₹{$rate->rate_per_gram}/g (#{$rate->id}){$alsoNote}",
                $rate,
            );
        });
    }
}

<?php

namespace App\Modules\Rates\Actions;

use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a rate entry together with the purities derived from it, unless one of them is the only approved
 * rate in effect for its metal and purity (for its branch, or globally): billing, valuation and the header
 * would fall back to zero. A pending request about the deleted rate is closed as rejected so it doesn't
 * wait forever on the approvals screen.
 */
class DeleteMetalRate
{
    /**
     * @return string a short description of the deleted entry, for the flash message
     *
     * @throws ValidationException
     */
    public function handle(MetalRate $rate, User $user): string
    {
        return DB::transaction(function () use ($rate, $user): string {
            $rate = MetalRate::query()->lockForUpdate()->findOrFail($rate->id);
            $derivedRates = $rate->derivedRates()->lockForUpdate()->get();
            $info = "{$rate->metal_type} {$rate->purity} @ ₹{$rate->rate_per_gram}";

            foreach ([$rate, ...$derivedRates] as $entry) {
                if ($entry->status === 'approved' && $entry->effective_at->lte(now()) && ! $this->hasOtherRateInEffect($entry)) {
                    $scope = $entry->branch_id ? 'for this branch' : 'for all branches';
                    $derivedNote = $entry->is($rate) ? '' : " derived from this {$rate->purity} entry";

                    DeleteGuard::refuse("Can't delete the {$entry->metal_type} {$entry->purity} rate{$derivedNote}: it is the only approved rate in effect {$scope}, so prices would fall to zero. Publish a new rate first, then delete this one.");
                }
            }

            if ($derivedRates->isNotEmpty()) {
                $info .= " and its {$derivedRates->count()} derived purities";
            }

            ApprovalRequest::query()
                ->lockForUpdate()
                ->whereMorphedTo('subject', MetalRate::class)
                ->where('subject_id', $rate->id)
                ->where('status', 'pending')
                ->get()
                ->each(fn (ApprovalRequest $request) => $request->update([
                    'status' => 'rejected',
                    'approved_by' => $user->id,
                    'decided_at' => now(),
                    'decision_notes' => 'Rate entry deleted before a decision.',
                ]));

            $id = $rate->id;
            $rate->derivedRates()->delete();
            $rate->delete();

            AuditService::log('MetalRates', 'delete', "Deleted rate {$info} (#{$id})");

            return $info;
        });
    }

    /**
     * Another approved rate already in effect that latestRate() would fall back to: same branch or global
     * for a branch rate, global only for a global rate. The rows are locked so two deletes can't each
     * count on the other's rate.
     */
    private function hasOtherRateInEffect(MetalRate $rate): bool
    {
        return MetalRate::query()
            ->lockForUpdate()
            ->whereKeyNot($rate->id)
            ->where('metal_type', $rate->metal_type)
            ->where('purity', $rate->purity)
            ->where('status', 'approved')
            ->where('effective_at', '<=', now())
            ->where(fn ($scope) => $rate->branch_id
                ? $scope->where('branch_id', $rate->branch_id)->orWhereNull('branch_id')
                : $scope->whereNull('branch_id'))
            ->first(['id']) !== null;
    }
}

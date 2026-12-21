<?php

namespace App\Modules\Rates\Actions;

use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Approve button on the rates screen. When the rate has a pending ApprovalRequest, that request is
 * decided too (with its linked rates), exactly as the approvals screen would. A rate without a request
 * of its own (an auto-calculated purity, or a rate from before requests existed) is approved alone.
 */
class ApproveMetalRate
{
    public function __construct(private DecideRateApproval $decider) {}

    /**
     * @throws ValidationException
     */
    public function handle(MetalRate $rate, User $approver): void
    {
        DB::transaction(function () use ($rate, $approver): void {
            $request = ApprovalRequest::query()
                ->lockForUpdate()
                ->whereMorphedTo('subject', MetalRate::class)
                ->where('subject_id', $rate->id)
                ->where('status', 'pending')
                ->latest('id')
                ->first();

            if (! $request) {
                $this->decider->decideRate($rate, true, $approver);

                return;
            }

            $this->decider->decide($request, true, $approver);

            $request->update([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'decided_at' => now(),
            ]);
        });
    }
}

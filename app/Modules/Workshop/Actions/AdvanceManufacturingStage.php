<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Workshop\Models\ManufacturingOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a karigar job forward and records the finished weight and metal loss. Completed is final, and
 * completing needs the finished weight so the metal loss is never left unrecorded.
 */
class AdvanceManufacturingStage
{
    /**
     * @throws ValidationException when the move is backwards, the job is completed, or the weight is wrong
     */
    public function handle(ManufacturingOrder $order, string $stage, ?float $actualWeight): ManufacturingOrder
    {
        return DB::transaction(function () use ($order, $stage, $actualWeight): ManufacturingOrder {
            $order = ManufacturingOrder::query()->lockForUpdate()->findOrFail($order->getKey());
            $previousStage = $order->stage;

            $this->ensureAllowed($order, $stage, $actualWeight);

            $updates = ['stage' => $stage];

            if ($actualWeight !== null) {
                $updates['actual_weight'] = $actualWeight;
                $updates['metal_loss'] = round((float) $order->issued_weight - $actualWeight, 3);
            }

            if ($stage === 'completed') {
                $updates['status'] = 'completed';
                $updates['completed_date'] = now();
            }

            $order->update($updates);

            AuditService::log('Manufacturing', 'stage', "Job {$order->job_no} moved from {$previousStage} to {$stage}", $order, [
                'from' => $previousStage,
                'to' => $stage,
                'actual_weight' => $actualWeight,
                'metal_loss' => $updates['metal_loss'] ?? null,
            ]);

            return $order;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureAllowed(ManufacturingOrder $order, string $stage, ?float $actualWeight): void
    {
        if ($order->isCompleted()) {
            throw ValidationException::withMessages(['stage' => "Job {$order->job_no} is already completed and can't change."]);
        }

        if ($stage === $order->stage && $actualWeight === null) {
            throw ValidationException::withMessages(['stage' => "Job {$order->job_no} is already at ".ManufacturingOrder::label($stage).'. Choose the next stage or enter the finished weight.']);
        }

        if ($stage !== $order->stage && ! in_array($stage, $order->nextStages(), true)) {
            throw ValidationException::withMessages(['stage' => "Job {$order->job_no} is at ".ManufacturingOrder::label($order->stage).' and can only move forward.']);
        }

        if ($actualWeight !== null && $this->milligrams($actualWeight) > $this->milligrams($order->issued_weight)) {
            throw ValidationException::withMessages(['actual_weight' => "The finished weight ({$actualWeight} g) can't be more than the {$order->issued_weight} g of metal issued for job {$order->job_no}."]);
        }

        if ($stage === 'completed' && $actualWeight === null && (float) $order->actual_weight <= 0) {
            throw ValidationException::withMessages(['actual_weight' => "Enter the finished weight to complete job {$order->job_no}, so the metal loss is recorded."]);
        }
    }

    private function milligrams(float|string $grams): int
    {
        return (int) round((float) $grams * 1000);
    }
}

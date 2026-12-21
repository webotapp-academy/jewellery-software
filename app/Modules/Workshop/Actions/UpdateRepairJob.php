<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a repair job forward and/or records money received for it. The amount received is added to what
 * was already paid and can't exceed the balance due; a job is only delivered once fully paid.
 */
class UpdateRepairJob
{
    /**
     * @throws ValidationException when the job is delivered, the move is backwards, or the amount is wrong
     */
    public function handle(RepairJob $job, string $status, float $received): RepairJob
    {
        return DB::transaction(function () use ($job, $status, $received): RepairJob {
            $job = RepairJob::query()->lockForUpdate()->findOrFail($job->getKey());
            $previousStatus = $job->status;
            $receivedPaise = $this->paise($received);
            $duePaise = $this->paise($job->repair_charges) - $this->paise($job->paid_amount);

            $this->ensureAllowed($job, $status, $receivedPaise, $duePaise);

            $paidPaise = $this->paise($job->paid_amount) + $receivedPaise;
            $job->update(['status' => $status, 'paid_amount' => $paidPaise / 100]);

            AuditService::log('RepairJob', $receivedPaise > 0 ? 'payment' : 'status', $this->describe($job, $previousStatus, $receivedPaise), $job, [
                'from' => $previousStatus,
                'to' => $status,
                'received' => $receivedPaise / 100,
                'paid_total' => $paidPaise / 100,
            ]);

            return $job;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureAllowed(RepairJob $job, string $status, int $receivedPaise, int $duePaise): void
    {
        if ($job->isDelivered()) {
            throw ValidationException::withMessages(['status' => "Repair {$job->job_no} has been delivered and is closed."]);
        }

        if ($status === $job->status && $receivedPaise === 0) {
            throw ValidationException::withMessages(['status' => "Repair {$job->job_no} is already ".RepairJob::label($status).'. Choose the next status or enter an amount received.']);
        }

        if ($status !== $job->status && ! in_array($status, $job->nextStatuses(), true)) {
            throw ValidationException::withMessages(['status' => "Repair {$job->job_no} is ".RepairJob::label($job->status).' and can only move forward.']);
        }

        if ($receivedPaise > max(0, $duePaise)) {
            throw ValidationException::withMessages(['paid_amount' => 'Only '.CurrencyFormatter::inr(max(0, $duePaise) / 100, 2)." is due on repair {$job->job_no}."]);
        }

        if ($status === 'delivered' && $receivedPaise < $duePaise) {
            throw ValidationException::withMessages(['status' => 'Collect the '.CurrencyFormatter::inr(($duePaise - $receivedPaise) / 100, 2)." still due before delivering repair {$job->job_no}."]);
        }
    }

    private function describe(RepairJob $job, string $previousStatus, int $receivedPaise): string
    {
        $parts = [];

        if ($job->status !== $previousStatus) {
            $parts[] = "moved from {$previousStatus} to {$job->status}";
        }

        if ($receivedPaise > 0) {
            $parts[] = 'received '.($receivedPaise / 100).", paid {$job->paid_amount} of {$job->repair_charges}";
        }

        return "Repair {$job->job_no} ".implode('; ', $parts);
    }

    private function paise(float|string|null $rupees): int
    {
        return (int) round((float) $rupees * 100);
    }
}

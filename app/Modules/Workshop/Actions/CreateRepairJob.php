<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registers a piece received for repair.
 */
class CreateRepairJob
{
    /**
     * @param  array{branch_id: int|string, customer_id: int|string, item_description: string, receiving_weight: float|string, artisan_id?: int|string|null, repair_charges: float|string, expected_delivery?: string|null, notes?: string|null}  $data
     */
    public function handle(array $data): RepairJob
    {
        return DB::transaction(function () use ($data): RepairJob {
            $job = UniqueCode::create(fn (): RepairJob => RepairJob::create([
                ...$data,
                'job_no' => 'REP-'.strtoupper(Str::random(6)),
                'paid_amount' => 0,
                'status' => 'received',
            ]));

            AuditService::log('RepairJob', 'create', "Received {$job->receiving_weight}g for repair {$job->job_no} ({$job->item_description}), charges {$job->repair_charges}", $job);

            return $job;
        });
    }
}

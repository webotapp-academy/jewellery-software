<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a repair job that has taken no money and has not been delivered.
 */
class DeleteRepairJob
{
    /**
     * @throws ValidationException when payments were received or the piece was delivered
     */
    public function handle(RepairJob $job): void
    {
        DB::transaction(function () use ($job): void {
            $job = RepairJob::query()->lockForUpdate()->findOrFail($job->getKey());

            if (($reason = $job->deletionBlocker()) !== null) {
                DeleteGuard::refuse($reason);
            }

            $job->delete();

            AuditService::log('RepairJob', 'delete', "Deleted repair job {$job->job_no}");
        });
    }
}

<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Workshop\Models\ManufacturingOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a job that is still at metal issue (e.g. entered by mistake). Later jobs keep the issued-metal record.
 */
class DeleteManufacturingOrder
{
    /**
     * @throws ValidationException when the job has moved past metal issue
     */
    public function handle(ManufacturingOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $order = ManufacturingOrder::query()->lockForUpdate()->findOrFail($order->getKey());

            if (($reason = $order->deletionBlocker()) !== null) {
                DeleteGuard::refuse($reason);
            }

            $order->delete();

            AuditService::log('Manufacturing', 'delete', "Deleted manufacturing order {$order->job_no}");
        });
    }
}

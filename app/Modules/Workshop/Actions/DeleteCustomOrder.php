<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Workshop\Models\CustomOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a custom order that has no advance, no invoice and no work started; others are cancelled instead.
 */
class DeleteCustomOrder
{
    /**
     * @throws ValidationException when the order has an advance, an invoice, or work has started
     */
    public function handle(CustomOrder $order): void
    {
        DB::transaction(function () use ($order): void {
            $order = CustomOrder::query()->lockForUpdate()->findOrFail($order->getKey());

            if (($reason = $order->deletionBlocker()) !== null) {
                DeleteGuard::refuse($reason);
            }

            $order->delete();

            AuditService::log('CustomOrder', 'delete', "Deleted custom order {$order->order_no}");
        });
    }
}

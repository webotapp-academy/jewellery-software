<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Workshop\Models\CustomOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a custom order along CustomOrder::TRANSITIONS. Delivered and cancelled are final.
 */
class ChangeCustomOrderStatus
{
    /**
     * @throws ValidationException when the order is final or the move isn't allowed from its current status
     */
    public function handle(CustomOrder $order, string $status): CustomOrder
    {
        return DB::transaction(function () use ($order, $status): CustomOrder {
            $order = CustomOrder::query()->lockForUpdate()->findOrFail($order->getKey());
            $previousStatus = $order->status;

            if ($order->isFinal()) {
                throw ValidationException::withMessages(['status' => "Custom order {$order->order_no} is ".CustomOrder::label($previousStatus)." and can't change."]);
            }

            if ($status === $previousStatus) {
                throw ValidationException::withMessages(['status' => "Custom order {$order->order_no} is already ".CustomOrder::label($status).'.']);
            }

            if (! in_array($status, $order->nextStatuses(), true)) {
                throw ValidationException::withMessages(['status' => "Custom order {$order->order_no} can't go from ".CustomOrder::label($previousStatus).' to '.CustomOrder::label($status).'.']);
            }

            $order->update(['status' => $status]);

            AuditService::log('CustomOrder', 'status', "Custom order {$order->order_no} moved from {$previousStatus} to {$status}", $order, [
                'from' => $previousStatus,
                'to' => $status,
            ]);

            return $order;
        });
    }
}

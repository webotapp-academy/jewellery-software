<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Workshop\Models\CustomOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Books a custom order straight into production (unchanged from before), with the advance already taken.
 */
class CreateCustomOrder
{
    /**
     * @param  array{branch_id: int|string, customer_id: int|string, title: string, metal_type: string, purity: string, estimated_weight: float|string, locked_rate?: float|string|null, estimated_amount: float|string, advance_paid?: float|string|null, expected_delivery?: string|null, design_notes?: string|null}  $data
     */
    public function handle(array $data): CustomOrder
    {
        return DB::transaction(function () use ($data): CustomOrder {
            $order = UniqueCode::create(fn (): CustomOrder => CustomOrder::create([
                ...$data,
                'advance_paid' => $data['advance_paid'] ?? 0,
                'order_no' => 'ORD-'.strtoupper(Str::random(6)),
                'status' => 'in_production',
            ]));

            AuditService::log('CustomOrder', 'create', "Booked custom order {$order->order_no} ({$order->title}), estimate {$order->estimated_amount}, advance {$order->advance_paid}", $order);

            return $order;
        });
    }
}

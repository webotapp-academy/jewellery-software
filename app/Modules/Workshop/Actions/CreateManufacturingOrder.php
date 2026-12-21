<?php

namespace App\Modules\Workshop\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Workshop\Models\ManufacturingOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues metal to a karigar and opens the job at the metal_issued stage.
 */
class CreateManufacturingOrder
{
    /**
     * @param  array{branch_id: int|string, artisan_id?: int|string|null, design_name: string, metal_type: string, purity: string, issued_weight: float|string, expected_weight?: float|string|null, labour_charge?: float|string|null, expected_date?: string|null}  $data
     */
    public function handle(array $data): ManufacturingOrder
    {
        return DB::transaction(function () use ($data): ManufacturingOrder {
            $order = UniqueCode::create(fn (): ManufacturingOrder => ManufacturingOrder::create([
                ...$data,
                'expected_weight' => $data['expected_weight'] ?? 0,
                'labour_charge' => $data['labour_charge'] ?? 0,
                'job_no' => 'MFG-'.strtoupper(Str::random(6)),
                'stage' => 'metal_issued',
                'status' => 'in_progress',
            ]));

            AuditService::log('Manufacturing', 'create', "Issued {$order->issued_weight}g for {$order->design_name}", $order);

            return $order;
        });
    }
}

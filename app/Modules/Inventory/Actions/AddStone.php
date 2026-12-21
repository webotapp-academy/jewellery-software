<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Inventory\Models\DiamondStone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AddStone
{
    /**
     * @param  array{stone_type: string, shape?: string|null, cut?: string|null, color?: string|null, clarity?: string|null, carat_weight: int|float|string, certificate_no?: string|null, certification_lab?: string|null, supplier_id?: int|string|null, cost_price: int|float|string, selling_price: int|float|string}  $data
     */
    public function handle(array $data): DiamondStone
    {
        return DB::transaction(function () use ($data): DiamondStone {
            $stone = UniqueCode::create(fn (): DiamondStone => DiamondStone::create([
                'stone_code' => 'STN-'.strtoupper(Str::random(6)),
                'stone_type' => $data['stone_type'],
                'shape' => $data['shape'] ?? null,
                'cut' => $data['cut'] ?? null,
                'color' => $data['color'] ?? null,
                'clarity' => $data['clarity'] ?? null,
                'carat_weight' => round((float) $data['carat_weight'], 3),
                'certificate_no' => $data['certificate_no'] ?? null,
                'certification_lab' => $data['certification_lab'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'cost_price' => (float) $data['cost_price'],
                'selling_price' => (float) $data['selling_price'],
                'status' => 'in_stock',
            ]));

            AuditService::log('Stones', 'create', "Added stone {$stone->stone_code} ({$stone->stone_type}, {$stone->carat_weight}ct)", $stone);

            return $stone;
        });
    }
}

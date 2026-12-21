<?php

namespace App\Modules\Dashboard\Support;

use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Facades\DB;

/**
 * Values the pieces in the vault from grouped SQL totals (one row per metal, purity and branch) instead of
 * loading every available piece.
 *
 * Each group is priced at the latest approved rate for its metal and purity. Gold purities without a rate
 * fall back to the 22K gold rate, as before. Any other metal without a rate is counted at zero metal value
 * and reported in unpriced_metals, so silver is never valued at the gold rate.
 */
class StockValuation
{
    /**
     * @return array{value: float, pieces: int, gold_weight: float, silver_weight: float, unpriced_metals: list<string>}
     */
    public static function calculate(?int $branchId, float $goldFallbackRate): array
    {
        $groups = InventoryItem::query()
            ->leftJoin('products', 'products.id', '=', 'inventory_items.product_id')
            ->where('inventory_items.status', 'available')
            ->when($branchId, fn ($query) => $query->where('inventory_items.branch_id', $branchId))
            ->groupBy('products.metal_type', 'inventory_items.purity', 'inventory_items.branch_id')
            ->select([
                'products.metal_type',
                'inventory_items.purity',
                'inventory_items.branch_id',
                DB::raw('COUNT(*) as pieces'),
                DB::raw('COALESCE(SUM(inventory_items.net_weight), 0) as net_weight'),
                DB::raw('COALESCE(SUM(inventory_items.stone_charge), 0) + COALESCE(SUM(inventory_items.diamond_charge), 0) as extras'),
            ])
            ->toBase()
            ->get();

        $result = ['value' => 0.0, 'pieces' => 0, 'gold_weight' => 0.0, 'silver_weight' => 0.0, 'unpriced_metals' => []];

        foreach ($groups as $group) {
            $metal = $group->metal_type ?? 'Gold';
            $netWeight = (float) $group->net_weight;
            $rate = MetalRate::latestRate($metal, (string) $group->purity, $group->branch_id !== null ? (int) $group->branch_id : null);

            if ($rate <= 0 && $metal === 'Gold') {
                $rate = $goldFallbackRate;
            }

            if ($rate <= 0 && $netWeight > 0 && ! in_array($metal, $result['unpriced_metals'], true)) {
                $result['unpriced_metals'][] = $metal;
            }

            $result['value'] += ($netWeight * $rate) + (float) $group->extras;
            $result['pieces'] += (int) $group->pieces;

            if ($metal === 'Gold') {
                $result['gold_weight'] += $netWeight;
            } elseif ($metal === 'Silver') {
                $result['silver_weight'] += $netWeight;
            }
        }

        return $result;
    }
}

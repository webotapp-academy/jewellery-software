<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registers one piece with its item code and barcode (both from the same running number), its
 * stock_in movement and an audit entry, all or nothing.
 */
class RegisterInventoryItem
{
    /**
     * @param  array{product_id: int|string, branch_id: int|string, counter_id?: int|string|null, supplier_id?: int|string|null, gross_weight: int|float|string, stone_weight?: int|float|string|null, diamond_weight?: int|float|string|null, purity?: string|null, huid?: string|null, hallmark_center?: string|null, hallmark_charge?: int|float|string|null, purchase_cost?: int|float|string|null, stone_charge?: int|float|string|null, diamond_charge?: int|float|string|null}  $data
     *
     * @throws ValidationException when another request linked the same HUID first
     */
    public function handle(array $data, User $user): InventoryItem
    {
        $product = Product::findOrFail($data['product_id']);
        $grossWeight = round((float) $data['gross_weight'], 3);
        $stoneWeight = round((float) ($data['stone_weight'] ?? 0), 3);

        $attributes = [
            'product_id' => $product->id,
            'branch_id' => $data['branch_id'],
            'counter_id' => $data['counter_id'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'gross_weight' => $grossWeight,
            'stone_weight' => $stoneWeight,
            'diamond_weight' => round((float) ($data['diamond_weight'] ?? 0), 3),
            'net_weight' => round($grossWeight - $stoneWeight, 3),
            'purity' => ($data['purity'] ?? null) ?: $product->purity,
            'huid' => ($data['huid'] ?? null) ?: null,
            'hallmark_center' => $data['hallmark_center'] ?? null,
            'hallmark_charge' => (float) ($data['hallmark_charge'] ?? 45),
            'purchase_cost' => (float) ($data['purchase_cost'] ?? 0),
            'stone_charge' => (float) ($data['stone_charge'] ?? 0),
            'diamond_charge' => (float) ($data['diamond_charge'] ?? 0),
            'other_charge' => 0,
            'status' => 'available',
        ];

        return DB::transaction(function () use ($attributes, $user): InventoryItem {
            $item = $this->createWithNextCode($attributes);

            StockMovement::create([
                'inventory_item_id' => $item->id,
                'branch_id' => $item->branch_id,
                'type' => 'stock_in',
                'reference' => $item->item_code,
                'notes' => 'Unique jewellery piece registered',
                'user_id' => $user->id,
            ]);

            AuditService::log('Inventory', 'create', "Registered piece {$item->item_code} ({$item->net_weight}g)", $item);

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private function createWithNextCode(array $attributes): InventoryItem
    {
        if ($attributes['huid'] !== null && InventoryItem::where('huid', $attributes['huid'])->exists()) {
            throw ValidationException::withMessages(['huid' => 'This HUID is already linked to another piece.']);
        }

        try {
            return UniqueCode::create(function (int $attempt) use ($attributes): InventoryItem {
                $number = str_pad((string) ((int) InventoryItem::max('id') + 1 + $attempt), 5, '0', STR_PAD_LEFT);

                return InventoryItem::create($attributes + ['item_code' => 'JW-'.$number, 'barcode' => '8901000'.$number]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($attributes['huid'] !== null && InventoryItem::where('huid', $attributes['huid'])->exists()) {
                throw ValidationException::withMessages(['huid' => 'This HUID is already linked to another piece.']);
            }

            throw $exception;
        }
    }
}

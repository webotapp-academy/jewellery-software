<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Inventory\Models\InventoryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Only a piece registered by mistake can be deleted. Once it is sold, billed, has stones set in it
 * or has moved through a transfer or adjustment, deleting it would erase that history (the foreign
 * keys cascade or null out), so it is marked lost/damaged instead.
 */
class DeleteInventoryItem
{
    /**
     * @throws ValidationException when the piece has history
     */
    public function handle(InventoryItem $inventoryItem): string
    {
        return DB::transaction(function () use ($inventoryItem): string {
            $item = InventoryItem::whereKey($inventoryItem->getKey())->lockForUpdate()->firstOrFail();
            $label = "piece {$item->item_code} (".number_format((float) $item->net_weight, 3).'g)';

            if ($item->status === 'sold') {
                DeleteGuard::refuse("Can't delete {$label}: it has been sold. Its sale record must keep pointing at it.");
            }

            DeleteGuard::ensureUnused($item, $label, InventoryItem::DELETE_GUARDS);

            $item->delete();
            AuditService::log('Inventory', 'delete', "Deleted inventory {$label} (#{$item->id})");

            return $label;
        });
    }
}

<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Inventory\Models\DiamondStone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A loose stone can be deleted. One that is set in a piece, or sold, is part of that piece's record.
 */
class DeleteStone
{
    /**
     * @throws ValidationException when the stone is set in jewellery or sold
     */
    public function handle(DiamondStone $stone): string
    {
        return DB::transaction(function () use ($stone): string {
            $stone = DiamondStone::whereKey($stone->getKey())->lockForUpdate()->firstOrFail();
            $code = $stone->stone_code;

            if ($stone->status === 'sold') {
                DeleteGuard::refuse("Can't delete stone {$code}: it has been sold.");
            }

            if ($stone->status === 'set_in_jewellery' || $stone->inventory_item_id !== null) {
                $piece = $stone->inventoryItem?->item_code;

                DeleteGuard::refuse("Can't delete stone {$code}: it is set in jewellery".($piece ? " (piece {$piece})" : '').'.');
            }

            $stone->delete();
            AuditService::log('Stones', 'delete', "Deleted stone {$code}");

            return $code;
        });
    }
}

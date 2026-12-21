<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\DeleteGuard;
use App\Modules\Inventory\Models\HallmarkRecord;
use App\Modules\Inventory\Models\InventoryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a hallmark record. If the piece still carries this record's HUID and no other record on the
 * piece holds that HUID, the HUID (and its hallmark centre and date) is unlinked from the piece too; a
 * different HUID on the piece, or one another record still backs, is left alone.
 * Records of sold pieces stay: the HUID printed on the invoice must remain traceable.
 */
class DeleteHallmarkRecord
{
    /**
     * @throws ValidationException when the piece has been sold
     */
    public function handle(HallmarkRecord $hallmark): string
    {
        return DB::transaction(function () use ($hallmark): string {
            $record = HallmarkRecord::whereKey($hallmark->getKey())->lockForUpdate()->firstOrFail();
            $item = InventoryItem::whereKey($record->inventory_item_id)->lockForUpdate()->first();
            $label = $record->huid ?: "#{$record->id}";

            if ($item?->status === 'sold') {
                DeleteGuard::refuse("Can't delete hallmark record {$label}: piece {$item->item_code} has been sold.");
            }

            $unlinked = $item !== null && $record->huid !== null && $item->huid === $record->huid
                && ! HallmarkRecord::where('inventory_item_id', $item->id)->where('huid', $record->huid)->whereKeyNot($record->id)->exists();

            if ($unlinked) {
                $item->update(['huid' => null, 'hallmark_center' => null, 'hallmark_date' => null]);
            }

            $record->delete();
            AuditService::log('Hallmark', 'delete', "Deleted hallmark record {$label}".($unlinked ? " and unlinked it from piece {$item->item_code}" : ''), $item);

            return $label;
        });
    }
}

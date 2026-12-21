<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\LabelPrintLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logs one tag print per piece when the user presses "Print all tags". Viewing the sheet no longer
 * writes anything. Only pieces that are on the sheet (available ones) are logged.
 */
class LogLabelPrints
{
    /**
     * @param  list<int>  $ids
     *
     * @throws ValidationException when none of the pieces can be labelled
     */
    public function handle(array $ids, User $user): int
    {
        return DB::transaction(function () use ($ids, $user): int {
            $items = InventoryItem::whereIn('id', $ids)->where('status', 'available')->get(['id', 'item_code']);

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['ids' => 'None of these pieces are available, so there are no tags to print.']);
            }

            foreach ($items as $item) {
                LabelPrintLog::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $user->id,
                    'label_type' => 'tag',
                    'copies' => 1,
                ]);
            }

            AuditService::log('Labels', 'print', "Printed {$items->count()} jewellery tag(s)", null, [
                'item_codes' => $items->pluck('item_code')->all(),
            ]);

            return $items->count();
        });
    }
}

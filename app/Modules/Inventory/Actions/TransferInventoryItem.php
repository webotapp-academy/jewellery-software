<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Moves one available piece to another branch, or to another counter in its own branch (or off its
 * counter, when no destination counter is chosen), and records
 * the transfer with a transfer_out movement at the source and a transfer_in at the destination.
 */
class TransferInventoryItem
{
    /**
     * @param  array{inventory_item_id: int|string, to_branch_id: int|string, to_counter_id?: int|string|null, notes?: string|null}  $data
     *
     * @throws ValidationException when the piece is not available or would not move
     */
    public function handle(array $data, User $user): StockTransfer
    {
        $toBranchId = (int) $data['to_branch_id'];
        $toCounterId = isset($data['to_counter_id']) ? (int) $data['to_counter_id'] : null;

        return DB::transaction(function () use ($data, $user, $toBranchId, $toCounterId): StockTransfer {
            $item = InventoryItem::whereKey($data['inventory_item_id'])->lockForUpdate()->firstOrFail();

            if ($item->status !== 'available') {
                throw ValidationException::withMessages([
                    'inventory_item_id' => "Piece {$item->item_code} is {$item->status}; only available pieces can be transferred.",
                ]);
            }

            $fromBranchId = (int) $item->branch_id;
            $fromCounterId = $item->counter_id === null ? null : (int) $item->counter_id;

            if ($fromBranchId === $toBranchId && $toCounterId === $fromCounterId) {
                throw ValidationException::withMessages([
                    'to_branch_id' => "Piece {$item->item_code} is already there. Choose another branch, or another counter in the same branch.",
                ]);
            }

            $transfer = UniqueCode::create(fn (): StockTransfer => StockTransfer::create([
                'transfer_no' => 'TRF-'.strtoupper(Str::random(6)),
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'from_counter_id' => $fromCounterId,
                'to_counter_id' => $toCounterId,
                'initiated_by' => $user->id,
                'approved_by' => $user->id,
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
                'transferred_at' => now(),
            ]));

            StockTransferItem::create(['stock_transfer_id' => $transfer->id, 'inventory_item_id' => $item->id]);
            $item->update(['branch_id' => $toBranchId, 'counter_id' => $toCounterId]);

            foreach ([['transfer_out', $fromBranchId], ['transfer_in', $toBranchId]] as [$type, $branchId]) {
                StockMovement::create([
                    'inventory_item_id' => $item->id,
                    'branch_id' => $branchId,
                    'type' => $type,
                    'reference' => $transfer->transfer_no,
                    'notes' => $data['notes'] ?? 'Branch/counter transfer',
                    'user_id' => $user->id,
                ]);
            }

            AuditService::log('Inventory', 'transfer', "Transferred piece {$item->item_code} ({$transfer->transfer_no})", $transfer, [
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'from_counter_id' => $fromCounterId,
                'to_counter_id' => $toCounterId,
            ]);

            return $transfer;
        });
    }
}

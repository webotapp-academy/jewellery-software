<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\UniqueCode;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records a stock adjustment on one piece and applies it:
 *  - damaged / lost set the status (lost also from damaged);
 *  - found brings a lost piece back to available;
 *  - weight_correction takes the corrected NET weight and recomputes gross = net + stone weight;
 *  - verification stamps verified_at.
 * A sold piece is never adjusted: its weight and status belong to the invoice.
 */
class AdjustInventoryItem
{
    /** @var list<string> */
    public const TYPES = ['damaged', 'lost', 'found', 'weight_correction', 'verification'];

    /** @var array<string, list<string>> adjustment type => statuses it may be applied to */
    private const ALLOWED_FROM = [
        'damaged' => ['available', 'reserved'],
        'lost' => ['available', 'reserved', 'damaged'],
        'found' => ['lost'],
        'weight_correction' => ['available', 'reserved', 'damaged'],
        'verification' => ['available', 'reserved', 'damaged'],
    ];

    /**
     * @param  array{inventory_item_id: int|string, type: string, new_weight?: int|float|string|null, reason: string}  $data
     *
     * @throws ValidationException when the piece's status does not allow this adjustment
     */
    public function handle(array $data, User $user): StockAdjustment
    {
        $type = $data['type'];

        return DB::transaction(function () use ($data, $user, $type): StockAdjustment {
            $item = InventoryItem::whereKey($data['inventory_item_id'])->lockForUpdate()->firstOrFail();

            if (! in_array($item->status, self::ALLOWED_FROM[$type], true)) {
                throw ValidationException::withMessages(['inventory_item_id' => $this->refusal($item, $type)]);
            }

            $previousNet = (float) $item->net_weight;
            $newNet = $type === 'weight_correction' ? round((float) $data['new_weight'], 3) : $previousNet;

            $adjustment = UniqueCode::create(fn (): StockAdjustment => StockAdjustment::create([
                'adjustment_no' => 'ADJ-'.strtoupper(Str::random(6)),
                'branch_id' => $item->branch_id,
                'inventory_item_id' => $item->id,
                'type' => $type,
                'previous_weight' => $previousNet,
                'new_weight' => $newNet,
                'reason' => $data['reason'],
                'status' => 'approved',
                'requested_by' => $user->id,
                'approved_by' => $user->id,
            ]));

            $item->update(match ($type) {
                'damaged', 'lost' => ['status' => $type],
                'found' => ['status' => 'available'],
                'weight_correction' => ['net_weight' => $newNet, 'gross_weight' => round($newNet + (float) $item->stone_weight, 3)],
                'verification' => ['verified_at' => now()],
            });

            StockMovement::create([
                'inventory_item_id' => $item->id,
                'branch_id' => $item->branch_id,
                'type' => 'adjustment',
                'reference' => $adjustment->adjustment_no,
                'notes' => "{$type}: {$data['reason']}",
                'user_id' => $user->id,
            ]);

            AuditService::log('Inventory', 'adjust', "Adjusted piece {$item->item_code}: {$type} ({$adjustment->adjustment_no})", $adjustment, [
                'previous_net_weight' => $previousNet,
                'new_net_weight' => $newNet,
                'status' => $item->status,
            ]);

            return $adjustment;
        });
    }

    private function refusal(InventoryItem $item, string $type): string
    {
        $piece = "Piece {$item->item_code}";

        return match (true) {
            $item->status === 'sold' => "{$piece} has been sold; a sold piece can't be adjusted.",
            $type === 'found' => "{$piece} is {$item->status}, not lost, so it can't be marked found.",
            $item->status === $type => "{$piece} is already marked {$type}.",
            $item->status === 'lost' => "{$piece} is marked lost. Mark it found first.",
            default => "{$piece} is {$item->status}; it can't be adjusted ({$type}) until it is back in stock.",
        };
    }
}

<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Inventory\Models\HallmarkRecord;
use App\Modules\Inventory\Models\InventoryItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a hallmarking step for a piece and, when a HUID is issued, links it to the piece, in one
 * transaction. A piece whose current HUID is backed by one of its hallmark records is refused a different
 * one (delete that record first, which unlinks it). A HUID with no record behind it, typed at registration
 * or carried over from legacy data, is replaced, and the audit entry names the HUID it replaced.
 */
class RecordHallmark
{
    private const DUPLICATE_HUID = 'This HUID is already linked to another piece.';

    /**
     * @param  array{inventory_item_id: int|string, center_name: string, dispatch_date: string, status: string, huid?: string|null, purity_verified?: string|null, charges?: int|float|string|null}  $data
     *
     * @throws ValidationException when the piece is sold, already has another recorded HUID, or the HUID is taken
     */
    public function handle(array $data): HallmarkRecord
    {
        $huid = ($data['huid'] ?? null) ?: null;
        $charges = (float) ($data['charges'] ?? 45);

        try {
            return DB::transaction(function () use ($data, $huid, $charges): HallmarkRecord {
                $item = InventoryItem::whereKey($data['inventory_item_id'])->lockForUpdate()->firstOrFail();

                $this->ensureCanTake($item, $huid);
                $replacedHuid = $huid !== null && $item->huid !== null && $item->huid !== $huid ? $item->huid : null;

                $record = HallmarkRecord::create([
                    'inventory_item_id' => $item->id,
                    'center_name' => $data['center_name'],
                    'dispatch_date' => $data['dispatch_date'],
                    'receipt_date' => $data['status'] !== 'dispatched' ? now() : null,
                    'huid' => $huid,
                    'purity_verified' => ($data['purity_verified'] ?? null) ?: ($huid ? $item->purity : null),
                    'charges' => $charges,
                    'status' => $data['status'],
                ]);

                if ($huid !== null) {
                    $item->update([
                        'huid' => $huid,
                        'hallmark_center' => $data['center_name'],
                        'hallmark_date' => now(),
                        'hallmark_charge' => $charges,
                    ]);
                }

                AuditService::log(
                    'Hallmark',
                    'create',
                    "Hallmark {$record->status} for piece {$item->item_code}".($huid ? " (HUID {$huid})" : '').($replacedHuid ? ", replacing unrecorded HUID {$replacedHuid}" : ''),
                    $record,
                    $replacedHuid ? ['replaced_huid' => $replacedHuid] : [],
                );

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['huid' => self::DUPLICATE_HUID]);
        }
    }

    /**
     * Re-checked under the row lock, so two requests for the same piece can't both link a HUID.
     *
     * @throws ValidationException
     */
    private function ensureCanTake(InventoryItem $item, ?string $huid): void
    {
        if ($item->status === 'sold') {
            throw ValidationException::withMessages(['inventory_item_id' => "Piece {$item->item_code} has been sold; its hallmark record can't change."]);
        }

        if ($huid === null) {
            return;
        }

        $currentHuidIsRecorded = $item->huid !== null && $item->huid !== $huid
            && HallmarkRecord::where('inventory_item_id', $item->id)->where('huid', $item->huid)->exists();

        if ($currentHuidIsRecorded) {
            throw ValidationException::withMessages(['huid' => "Piece {$item->item_code} already carries HUID {$item->huid}. Delete that hallmark record first if the HUID really has to change."]);
        }

        $takenElsewhere = InventoryItem::where('huid', $huid)->whereKeyNot($item->id)->exists()
            || HallmarkRecord::where('huid', $huid)->where('inventory_item_id', '!=', $item->id)->exists();

        if ($takenElsewhere) {
            throw ValidationException::withMessages(['huid' => self::DUPLICATE_HUID]);
        }
    }
}

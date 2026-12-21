<?php

namespace App\Modules\OldGold\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends an approved receipt's gold to a refinery, once.
 */
class TransferOldGoldToRefinery
{
    /**
     * @throws ValidationException (key "refinery") when the receipt is pending, rejected or already sent
     */
    public function handle(OldGoldPurchase $record, string $refineryName): OldGoldPurchase
    {
        return DB::transaction(function () use ($record, $refineryName): OldGoldPurchase {
            $record = OldGoldPurchase::lockForUpdate()->findOrFail($record->id);

            if (! $record->canGoToRefinery()) {
                throw ValidationException::withMessages(['refinery' => match (true) {
                    $record->status === 'refinery_transferred' || $record->refinery_transfer_date !== null => "{$record->receipt_no} was already sent to {$record->refinery_name}.",
                    default => "{$record->receipt_no} is ".str_replace('_', ' ', $record->status).'. Only approved receipts can go to the refinery.',
                }]);
            }

            $record->update([
                'status' => 'refinery_transferred',
                'refinery_name' => $refineryName,
                'refinery_transfer_date' => now(),
            ]);

            AuditService::log('OldGold', 'refinery_transfer', "Sent old gold {$record->receipt_no} to {$refineryName}", $record);

            return $record;
        });
    }
}

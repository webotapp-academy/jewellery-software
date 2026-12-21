<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;

/**
 * Puts an invoice's pieces back into stock when the sale is undone (cancel, approved return).
 *
 * A piece is restored only while it is still 'sold' and this invoice is its latest sale. A piece that was
 * restored before and sold again on another invoice, or marked damaged or lost since, stays as it is.
 * Call inside a transaction.
 */
class SoldPieces
{
    /**
     * @return list<string> item codes that went back into stock
     */
    public static function restore(Invoice $invoice, string $movementType, string $note, User $user): array
    {
        $pieceIds = $invoice->items()->whereNotNull('inventory_item_id')->pluck('inventory_item_id')->unique();
        $restored = [];

        foreach (InventoryItem::whereIn('id', $pieceIds)->lockForUpdate()->get() as $piece) {
            if ($piece->status !== 'sold' || self::latestSaleInvoiceId($piece) !== $invoice->id) {
                continue;
            }

            $piece->update(['status' => 'available']);
            StockMovement::create([
                'inventory_item_id' => $piece->id,
                'branch_id' => $piece->branch_id,
                'type' => $movementType,
                'reference' => $invoice->invoice_no,
                'notes' => $note,
                'user_id' => $user->id,
            ]);
            $restored[] = $piece->item_code;
        }

        return $restored;
    }

    /**
     * The newest non-estimate invoice line that sold this piece.
     */
    private static function latestSaleInvoiceId(InventoryItem $piece): ?int
    {
        $invoiceId = InvoiceItem::query()
            ->where('inventory_item_id', $piece->id)
            ->whereHas('invoice', fn ($query) => $query->where('invoice_type', '!=', 'estimate'))
            ->latest('id')
            ->value('invoice_id');

        return $invoiceId === null ? null : (int) $invoiceId;
    }
}

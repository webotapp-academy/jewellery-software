<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Inventory\Actions\AdjustInventoryItem;
use App\Modules\Inventory\Actions\TransferInventoryItem;
use App\Modules\Inventory\Http\Requests\AdjustStockRequest;
use App\Modules\Inventory\Http\Requests\TransferStockRequest;
use App\Modules\Inventory\Models\InventoryItem;
use Illuminate\Http\RedirectResponse;

class StockControlController extends Controller
{
    public function transfer(TransferStockRequest $request, TransferInventoryItem $transferItem): RedirectResponse
    {
        $transfer = $transferItem->handle($request->validated(), $request->user());
        $itemCode = InventoryItem::whereKey($request->validated('inventory_item_id'))->value('item_code');

        return back()->with('success', "Item {$itemCode} transferred ({$transfer->transfer_no}).");
    }

    public function adjust(AdjustStockRequest $request, AdjustInventoryItem $adjustItem): RedirectResponse
    {
        $adjustment = $adjustItem->handle($request->validated(), $request->user());

        return back()->with('success', "Stock adjustment {$adjustment->adjustment_no} recorded.");
    }
}

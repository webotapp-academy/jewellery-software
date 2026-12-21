<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Inventory\Actions\LogLabelPrints;
use App\Modules\Inventory\Http\Requests\LabelItemsRequest;
use App\Modules\Inventory\Models\InventoryItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * The tag sheet is a read-only preview. A print is logged by the "Print all tags" button, which
 * opens the print dialog and then posts the ids on the sheet to print().
 */
class LabelController extends Controller
{
    public function show(LabelItemsRequest $request): View
    {
        $ids = $request->ids();

        $items = InventoryItem::with('product')
            ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids))
            ->where('status', 'available')
            ->orderBy('id')
            ->take(LabelItemsRequest::SHEET_SIZE)
            ->get();

        return view('inventory::labels', ['items' => $items]);
    }

    public function print(LabelItemsRequest $request, LogLabelPrints $logPrints): RedirectResponse
    {
        $count = $logPrints->handle($request->ids(), $request->user());

        return back()->with('success', "Logged {$count} tag print(s).");
    }
}

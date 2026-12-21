<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Inventory\Actions\AddStone;
use App\Modules\Inventory\Actions\DeleteHallmarkRecord;
use App\Modules\Inventory\Actions\DeleteStone;
use App\Modules\Inventory\Actions\RecordHallmark;
use App\Modules\Inventory\Http\Requests\StoreHallmarkRequest;
use App\Modules\Inventory\Http\Requests\StoreStoneRequest;
use App\Modules\Inventory\Models\DiamondStone;
use App\Modules\Inventory\Models\HallmarkRecord;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Support\MetalPurities;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class StonesHallmarkController extends Controller
{
    public function index(): View
    {
        return view('inventory::stones_hallmark', [
            'stones' => DiamondStone::with(['supplier', 'inventoryItem.product'])->latest()->get(),
            'hallmarks' => HallmarkRecord::with('inventoryItem.product')->latest()->get(),
            'items' => InventoryItem::with('product')->where('status', 'available')->get(),
            'suppliers' => Supplier::where('is_active', true)->get(),
            'stoneTypes' => StoreStoneRequest::STONE_TYPES,
            'purities' => MetalPurities::purities(),
        ]);
    }

    public function storeStone(StoreStoneRequest $request, AddStone $addStone): RedirectResponse
    {
        $stone = $addStone->handle($request->validated());

        return back()->with('success', "Stone {$stone->stone_code} added to inventory.");
    }

    public function destroyStone(DiamondStone $stone, DeleteStone $deleteStone): RedirectResponse
    {
        $code = $deleteStone->handle($stone);

        return back()->with('success', "Stone {$code} deleted.");
    }

    public function storeHallmark(StoreHallmarkRequest $request, RecordHallmark $recordHallmark): RedirectResponse
    {
        $recordHallmark->handle($request->validated());

        return back()->with('success', 'Hallmark / HUID record saved.');
    }

    public function destroyHallmark(HallmarkRecord $hallmark, DeleteHallmarkRecord $deleteRecord): RedirectResponse
    {
        $label = $deleteRecord->handle($hallmark);

        return back()->with('success', "Hallmark record {$label} deleted.");
    }
}

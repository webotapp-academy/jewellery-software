<?php

namespace App\Modules\Inventory;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Support\BusinessIdentityComposer;
use App\Modules\Inventory\Models\Category;
use App\Modules\Inventory\Models\Consumable;
use App\Modules\Inventory\Models\DiamondStone;
use App\Modules\Inventory\Models\HallmarkRecord;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\LabelPrintLog;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferItem;
use App\Modules\Inventory\Models\Subcategory;
use Illuminate\Support\Facades\View;

class InventoryServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'inventory';

    protected array $morphMap = [
        'category' => Category::class,
        'consumable' => Consumable::class,
        'diamond_stone' => DiamondStone::class,
        'hallmark_record' => HallmarkRecord::class,
        'inventory_item' => InventoryItem::class,
        'label_print_log' => LabelPrintLog::class,
        'product' => Product::class,
        'stock_adjustment' => StockAdjustment::class,
        'stock_movement' => StockMovement::class,
        'stock_transfer' => StockTransfer::class,
        'stock_transfer_item' => StockTransferItem::class,
        'subcategory' => Subcategory::class,
    ];

    public function boot(): void
    {
        parent::boot();

        View::composer('inventory::labels', BusinessIdentityComposer::class);
    }
}

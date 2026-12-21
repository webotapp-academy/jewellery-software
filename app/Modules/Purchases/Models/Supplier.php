<?php

namespace App\Modules\Purchases\Models;

use App\Modules\Inventory\Models\DiamondStone;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    /** @var array<string, string> Supplier categories => label, as offered by the supplier form. */
    public const CATEGORIES = [
        'gold_supplier' => 'Gold Supplier',
        'silver_supplier' => 'Silver Supplier',
        'diamond_supplier' => 'Diamond Supplier',
        'manufacturer' => 'Jewellery Manufacturer',
    ];

    /** Indian GSTIN: 2-digit state code, PAN, entity number, 'Z', check character. */
    public const GSTIN_PATTERN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    protected $guarded = ['id'];

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function purchaseInvoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function diamondStones(): HasMany
    {
        return $this->hasMany(DiamondStone::class);
    }
}

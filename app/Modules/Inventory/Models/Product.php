<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Crm\Models\CustomerWishlist;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Product extends Model
{
    /**
     * Rows that cascade with a product and so block deleting it (relation => plural label for the
     * refusal). Eager-count these with withCount(array_keys(...)) in lists that call isDeletable().
     *
     * @var array<string, string>
     */
    public const DELETE_GUARDS = [
        'inventoryItems' => 'inventory piece(s)',
        'wishlists' => 'customer wishlist entr(ies)',
    ];

    protected $guarded = ['id'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory()
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function inventoryItems()
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(CustomerWishlist::class);
    }

    /**
     * Whether DeleteProduct would accept this product: none of DELETE_GUARDS in use. Uses the
     * {relation}_count attributes when withCount loaded them, otherwise counts each relation.
     */
    public function isDeletable(): bool
    {
        foreach (array_keys(self::DELETE_GUARDS) as $relation) {
            $countAttribute = Str::snake($relation).'_count';
            $count = array_key_exists($countAttribute, $this->getAttributes())
                ? (int) $this->getAttribute($countAttribute)
                : $this->{$relation}()->count();

            if ($count > 0) {
                return false;
            }
        }

        return true;
    }
}

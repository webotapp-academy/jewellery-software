<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Counter;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class InventoryItem extends Model
{
    /**
     * History that blocks deleting a piece (relation => plural label for the refusal). Eager-count
     * these with withCount(array_keys(...)) in lists that call isDeletable().
     *
     * @var array<string, string>
     */
    public const DELETE_GUARDS = [
        'invoiceItems' => 'invoice line(s)',
        'stones' => 'stone(s) set in it',
        'transferItems' => 'stock transfer(s)',
        'adjustments' => 'stock adjustment(s)',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hallmark_date' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function counter()
    {
        return $this->belongsTo(Counter::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function hallmarkRecords()
    {
        return $this->hasMany(HallmarkRecord::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function stones(): HasMany
    {
        return $this->hasMany(DiamondStone::class);
    }

    public function transferItems(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function labelPrintLogs(): HasMany
    {
        return $this->hasMany(LabelPrintLog::class);
    }

    /**
     * Whether DeleteInventoryItem would accept this piece: not sold and none of DELETE_GUARDS in use.
     * Uses the {relation}_count attributes when withCount loaded them, otherwise counts each relation.
     */
    public function isDeletable(): bool
    {
        if ($this->status === 'sold') {
            return false;
        }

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

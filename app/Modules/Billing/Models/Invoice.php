<?php

namespace App\Modules\Billing\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['billed_at' => 'datetime'];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesperson()
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function modifications()
    {
        return $this->hasMany(InvoiceModification::class);
    }

    public function salesReturns()
    {
        return $this->hasMany(SalesReturn::class);
    }

    /** Old-gold receipts deducted on this bill. */
    public function oldGoldPurchases()
    {
        return $this->hasMany(OldGoldPurchase::class);
    }

    /**
     * Whether the cancel action would accept this invoice (a pending return also blocks it, checked there).
     */
    public function isCancellable(): bool
    {
        return $this->invoice_type !== 'estimate' && ! in_array($this->status, ['cancelled', 'returned'], true);
    }

    /** Only estimates and cancelled invoices may be deleted. */
    public function isDeletable(): bool
    {
        return $this->invoice_type === 'estimate' || $this->status === 'cancelled';
    }
}

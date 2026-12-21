<?php

namespace App\Modules\Billing\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Crm\Models\Customer;
use Illuminate\Database\Eloquent\Model;

class SalesReturn extends Model
{
    protected $guarded = ['id'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /** Approved returns changed the invoice and the stock, so they stay. */
    public function isDeletable(): bool
    {
        return in_array($this->status, ['pending_approval', 'rejected'], true);
    }
}

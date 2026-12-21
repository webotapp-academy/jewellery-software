<?php

namespace App\Modules\OldGold\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\Branch;
use App\Modules\Crm\Models\Customer;
use Illuminate\Database\Eloquent\Model;

class OldGoldPurchase extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'customer_declaration' => 'boolean',
            'refinery_transfer_date' => 'date',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Approved and still in the shop's custody. Gold exchanged on a bill is the usual refinery lot, so a
     * receipt adjusted on an invoice may go too; its status change keeps it from being adjusted again.
     */
    public function canGoToRefinery(): bool
    {
        return $this->status === 'approved' && $this->refinery_transfer_date === null;
    }

    /**
     * Only a receipt the shop never accepted (pending or rejected) and that no bill uses can be deleted. An
     * approved receipt is the custody record of gold the shop holds or sent on, so it stays.
     */
    public function isDeletable(): bool
    {
        return in_array($this->status, ['pending_approval', 'rejected'], true) && $this->invoice_id === null;
    }
}

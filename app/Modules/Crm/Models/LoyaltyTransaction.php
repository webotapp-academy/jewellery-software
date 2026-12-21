<?php

namespace App\Modules\Crm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One loyalty ledger line. earn and redeem store positive points (redeem is shown as a deduction);
 * adjust stores a signed correction.
 */
class LoyaltyTransaction extends Model
{
    protected $guarded = ['id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Effect on the customer's balance: negative for redemptions and downward corrections.
     */
    public function signedPoints(): int
    {
        return $this->type === 'redeem' ? -abs($this->points) : $this->points;
    }
}

<?php

namespace App\Modules\Purchases\Models;

use App\Modules\Core\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseInvoice extends Model
{
    /** @var list<string> Metals offered by the purchase bill form. */
    public const METALS = ['Gold', 'Silver', 'Platinum'];

    /** @var list<string> Statuses that can no longer take a payment. */
    public const CLOSED_STATUSES = ['returned', 'cancelled'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bill_date' => 'date'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /**
     * Amount still owed on the bill, never below zero.
     */
    public function amountDue(): float
    {
        return max(0.0, round((float) $this->total_amount - (float) $this->paid_amount, 2));
    }

    /**
     * Payment status for a bill that has received $paid out of $total.
     */
    public static function statusFor(float $paid, float $total): string
    {
        if (round($paid, 2) >= round($total, 2)) {
            return 'paid';
        }

        return $paid > 0 ? 'partial' : 'unpaid';
    }
}

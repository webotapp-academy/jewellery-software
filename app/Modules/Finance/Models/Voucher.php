<?php

namespace App\Modules\Finance\Models;

use App\Modules\Core\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voucher extends Model
{
    /**
     * Voucher types => label. Payment takes money out of the account, receipt puts money in,
     * contra moves it from the account to the contra account, journal is a record only.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'receipt' => 'Receipt',
        'payment' => 'Payment',
        'journal' => 'Journal',
        'contra' => 'Contra',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['voucher_date' => 'date', 'balance_applied' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'account_id');
    }

    public function contraAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'contra_account_id');
    }
}

<?php

namespace App\Modules\Schemes\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeInstallment extends Model
{
    /** @var array<string, string> How an installment can be collected => label. */
    public const METHODS = [
        'cash' => 'Cash',
        'upi' => 'UPI',
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
        'cheque' => 'Cheque',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'paid_date' => 'date'];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(GoldScheme::class, 'gold_scheme_id');
    }
}

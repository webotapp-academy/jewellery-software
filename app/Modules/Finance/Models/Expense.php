<?php

namespace App\Modules\Finance\Models;

use App\Modules\Core\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    /** @var array<string, string> Accepted "paid via" values => label, as offered by the expense form. */
    public const PAID_VIA = [
        'cash' => 'Cash',
        'bank' => 'Bank',
        'upi' => 'UPI',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expense_date' => 'date'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}

<?php

namespace App\Modules\Admin\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;

class SalaryPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_at' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

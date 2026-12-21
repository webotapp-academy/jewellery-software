<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\Branch;
use Illuminate\Database\Eloquent\Model;

class Consumable extends Model
{
    protected $guarded = ['id'];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}

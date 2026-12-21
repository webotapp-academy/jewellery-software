<?php

namespace App\Modules\OldGold;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\OldGold\Models\OldGoldPurchase;

class OldGoldServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'old-gold';

    protected array $morphMap = [
        'old_gold_purchase' => OldGoldPurchase::class,
    ];
}

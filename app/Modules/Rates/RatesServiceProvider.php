<?php

namespace App\Modules\Rates;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Rates\Models\DiamondRateConfig;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Support\Facades\View;

class RatesServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'rates';

    protected array $morphMap = [
        'diamond_rate_config' => DiamondRateConfig::class,
        'metal_rate' => MetalRate::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // The header ticker in Core's layout. latestRate() returns 0 when no approved rate exists; the layout shows "Not set".
        View::composer('core::layouts.app', fn ($view) => $view->with('tickerRates', [
            '24K' => MetalRate::latestRate('Gold', '24K'),
            '22K' => MetalRate::latestRate('Gold', '22K'),
            'Silver' => MetalRate::latestRate('Silver', '999'),
        ]));
    }
}

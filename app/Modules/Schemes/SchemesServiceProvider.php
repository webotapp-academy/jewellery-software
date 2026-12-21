<?php

namespace App\Modules\Schemes;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Schemes\Models\SchemeInstallment;

class SchemesServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'schemes';

    protected array $morphMap = [
        'gold_scheme' => GoldScheme::class,
        'scheme_installment' => SchemeInstallment::class,
    ];
}

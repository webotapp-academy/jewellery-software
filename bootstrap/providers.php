<?php

use App\Modules\Admin\AdminServiceProvider;
use App\Modules\Billing\BillingServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\Crm\CrmServiceProvider;
use App\Modules\Dashboard\DashboardServiceProvider;
use App\Modules\Finance\FinanceServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
use App\Modules\OldGold\OldGoldServiceProvider;
use App\Modules\Purchases\PurchasesServiceProvider;
use App\Modules\Rates\RatesServiceProvider;
use App\Modules\Schemes\SchemesServiceProvider;
use App\Modules\Settings\SettingsServiceProvider;
use App\Modules\Workshop\WorkshopServiceProvider;

// One provider per module in app/Modules. Core first: the others use its layout, components and middleware.
return [
    CoreServiceProvider::class,
    AdminServiceProvider::class,
    BillingServiceProvider::class,
    CrmServiceProvider::class,
    DashboardServiceProvider::class,
    FinanceServiceProvider::class,
    InventoryServiceProvider::class,
    OldGoldServiceProvider::class,
    PurchasesServiceProvider::class,
    RatesServiceProvider::class,
    SchemesServiceProvider::class,
    SettingsServiceProvider::class,
    WorkshopServiceProvider::class,
];

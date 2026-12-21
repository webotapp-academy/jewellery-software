<?php

namespace App\Modules\Workshop;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Workshop\Models\CustomOrder;
use App\Modules\Workshop\Models\ManufacturingOrder;
use App\Modules\Workshop\Models\RepairJob;

class WorkshopServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'workshop';

    protected array $morphMap = [
        'custom_order' => CustomOrder::class,
        'manufacturing_order' => ManufacturingOrder::class,
        'repair_job' => RepairJob::class,
    ];
}

<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Workshop\Models\CustomOrder;
use App\Modules\Workshop\Models\ManufacturingOrder;
use App\Modules\Workshop\Models\RepairJob;
use App\Modules\Workshop\Support\WorkshopRules;
use Illuminate\View\View;

class WorkshopController extends Controller
{
    /** Rows per list; each list pages on its own query-string key. */
    private const PER_PAGE = 15;

    public function index(): View
    {
        return view('workshop::index', [
            'manufacturingOrders' => ManufacturingOrder::with(['branch', 'artisan'])->latest()->latest('id')->paginate(self::PER_PAGE, pageName: 'mfg_page'),
            'customOrders' => CustomOrder::with(['branch', 'customer'])->latest()->latest('id')->paginate(self::PER_PAGE, pageName: 'custom_page'),
            'repairJobs' => RepairJob::with(['branch', 'customer', 'artisan'])->latest()->latest('id')->paginate(self::PER_PAGE, pageName: 'repair_page'),
            'branches' => Branch::where('is_active', true)->get(),
            'customers' => Customer::orderBy('name')->get(),
            'artisans' => User::where('role', 'artisan')->where('is_active', true)->orderBy('name')->get(),
            'metals' => WorkshopRules::METALS,
            'purities' => WorkshopRules::purities(),
            'rate22k' => MetalRate::latestRate('Gold', '22K'),
        ]);
    }
}

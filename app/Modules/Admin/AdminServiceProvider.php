<?php

namespace App\Modules\Admin;

use App\Modules\Admin\Models\Attendance;
use App\Modules\Admin\Models\LeaveRequest;
use App\Modules\Admin\Models\SalaryPayment;
use App\Modules\Core\ModuleServiceProvider;

class AdminServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'admin';

    protected array $morphMap = [
        'attendance' => Attendance::class,
        'leave_request' => LeaveRequest::class,
        'salary_payment' => SalaryPayment::class,
    ];
}

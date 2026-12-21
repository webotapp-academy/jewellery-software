<?php

namespace App\Modules\Finance;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\FinancialAccount;
use App\Modules\Finance\Models\Voucher;

class FinanceServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'finance';

    protected array $morphMap = [
        'expense' => Expense::class,
        'financial_account' => FinancialAccount::class,
        'voucher' => Voucher::class,
    ];
}

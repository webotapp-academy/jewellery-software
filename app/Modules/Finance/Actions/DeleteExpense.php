<?php

namespace App\Modules\Finance\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Finance\Models\Expense;

class DeleteExpense
{
    /**
     * Expenses change no account balance, so deleting one needs no reversal.
     */
    public function handle(Expense $expense): void
    {
        $expense->delete();

        AuditService::log('Finance', 'delete_expense', "Deleted expense {$expense->category} (".CurrencyFormatter::inr($expense->amount, 2).')');
    }
}

<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Finance\Actions\DeleteExpense;
use App\Modules\Finance\Actions\RecordExpense;
use App\Modules\Finance\Http\Requests\StoreExpenseRequest;
use App\Modules\Finance\Models\Expense;
use Illuminate\Http\RedirectResponse;

class ExpenseController extends Controller
{
    public function store(StoreExpenseRequest $request, RecordExpense $recordExpense): RedirectResponse
    {
        $recordExpense->handle($request->validated(), $request->user());

        return back()->with('success', 'Expense recorded.');
    }

    public function destroy(Expense $expense, DeleteExpense $deleteExpense): RedirectResponse
    {
        $deleteExpense->handle($expense);

        return back()->with('success', "Expense {$expense->category} (".CurrencyFormatter::inr($expense->amount, 2).') deleted.');
    }
}

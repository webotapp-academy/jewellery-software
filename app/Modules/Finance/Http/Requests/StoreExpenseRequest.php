<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'accounts') already decides who may record expenses.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'category' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999999.99', 'decimal:0,2'],
            'expense_date' => ['required', 'date'],
            'paid_via' => ['required', Rule::in(array_keys(Expense::PAID_VIA))],
            'description' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.exists' => 'Choose an active branch.',
            'paid_via.in' => 'Choose how the expense was paid from the list.',
        ];
    }
}

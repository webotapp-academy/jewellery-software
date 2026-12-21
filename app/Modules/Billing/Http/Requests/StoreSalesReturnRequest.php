<?php

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A sales return, exchange or refund against one invoice. The caps that need the invoice (value within
 * the bill, one active return per invoice) are checked by CreateSalesReturn under a lock.
 */
class StoreSalesReturnRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'pos') already decides who may record returns.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'return_type' => ['required', Rule::in(['return', 'exchange', 'refund'])],
            'return_weight' => ['required', 'numeric', 'min:0', 'max:99999'],
            'tested_purity' => ['nullable', 'string', 'max:20'],
            'return_value' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'refund_amount' => ['required', 'numeric', 'min:0', 'lte:return_value'],
            'condition' => ['required', 'string', 'max:30'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'refund_amount.lte' => 'The refund can\'t be more than the return value.',
        ];
    }
}

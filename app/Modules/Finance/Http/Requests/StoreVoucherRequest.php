<?php

namespace App\Modules\Finance\Http\Requests;

use App\Modules\Finance\Models\Voucher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVoucherRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'accounts') already decides who may post vouchers.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Whether the account would go below zero is checked by PostVoucher after it locks the accounts.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'type' => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'contra_account_id' => ['nullable', 'integer', 'required_if:type,contra', 'prohibited_unless:type,contra', 'different:account_id', 'exists:financial_accounts,id'],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99', 'decimal:0,2'],
            'voucher_date' => ['required', 'date'],
            'narration' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.exists' => 'Choose an active branch.',
            'type.in' => 'Choose a voucher type from the list.',
            'contra_account_id.required_if' => 'Choose the account a contra voucher moves the money to.',
            'contra_account_id.prohibited_unless' => 'Only a contra voucher moves money to a second account; clear "Move to account" or change the type to Contra.',
            'contra_account_id.different' => 'A contra voucher must move money to a different account.',
        ];
    }
}

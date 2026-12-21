<?php

namespace App\Modules\Schemes\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoldSchemeRequest extends FormRequest
{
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
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'scheme_name' => ['required', 'string', 'max:255'],
            'monthly_amount' => ['required', 'numeric', 'min:500', 'max:10000000'],
            'duration_months' => ['required', 'integer', 'min:3', 'max:36'],
            'bonus_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'start_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.exists' => 'Choose an active branch.',
        ];
    }
}

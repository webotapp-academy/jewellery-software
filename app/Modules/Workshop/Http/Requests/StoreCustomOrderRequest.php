<?php

namespace App\Modules\Workshop\Http\Requests;

use App\Modules\Workshop\Support\WorkshopRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomOrderRequest extends FormRequest
{
    /**
     * The route's can:module,'custom_orders' middleware already decides access.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', WorkshopRules::activeBranch()],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'title' => ['required', 'string', 'max:255'],
            ...WorkshopRules::metalAndPurity((string) $this->input('metal_type')),
            'estimated_weight' => ['required', 'numeric', 'min:0.1', 'max:'.WorkshopRules::MAX_WEIGHT],
            'locked_rate' => ['nullable', 'numeric', 'min:0', 'max:'.WorkshopRules::MAX_AMOUNT],
            'estimated_amount' => ['required', 'numeric', 'min:1', 'max:'.WorkshopRules::MAX_AMOUNT],
            'advance_paid' => ['nullable', 'numeric', 'min:0', 'lte:estimated_amount'],
            'expected_delivery' => ['nullable', 'date'],
            'design_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return WorkshopRules::messages() + [
            'advance_paid.lte' => 'The advance can\'t be more than the estimated amount.',
        ];
    }
}

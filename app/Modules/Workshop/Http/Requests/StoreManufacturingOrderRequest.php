<?php

namespace App\Modules\Workshop\Http\Requests;

use App\Modules\Workshop\Support\WorkshopRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreManufacturingOrderRequest extends FormRequest
{
    /**
     * The route's can:module,'manufacturing' middleware already decides access.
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
            'artisan_id' => ['nullable', 'integer', WorkshopRules::activeArtisan()],
            'design_name' => ['required', 'string', 'max:255'],
            ...WorkshopRules::metalAndPurity((string) $this->input('metal_type')),
            'issued_weight' => ['required', 'numeric', 'min:0.1', 'max:'.WorkshopRules::MAX_WEIGHT],
            'expected_weight' => ['nullable', 'numeric', 'min:0', 'lte:issued_weight'],
            'labour_charge' => ['nullable', 'numeric', 'min:0', 'max:'.WorkshopRules::MAX_AMOUNT],
            'expected_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return WorkshopRules::messages() + [
            'expected_weight.lte' => 'The expected weight can\'t be more than the metal issued.',
        ];
    }
}

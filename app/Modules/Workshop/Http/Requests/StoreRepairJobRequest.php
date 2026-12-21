<?php

namespace App\Modules\Workshop\Http\Requests;

use App\Modules\Workshop\Support\WorkshopRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreRepairJobRequest extends FormRequest
{
    /**
     * The route's can:module,'repairs' middleware already decides access.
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
            'item_description' => ['required', 'string', 'max:255'],
            'receiving_weight' => ['required', 'numeric', 'min:0.01', 'max:'.WorkshopRules::MAX_WEIGHT],
            'artisan_id' => ['nullable', 'integer', WorkshopRules::activeArtisan()],
            'repair_charges' => ['required', 'numeric', 'min:0', 'max:'.WorkshopRules::MAX_AMOUNT],
            'expected_delivery' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return WorkshopRules::messages();
    }
}

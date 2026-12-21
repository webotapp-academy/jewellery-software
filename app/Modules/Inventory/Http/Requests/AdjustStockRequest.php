<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Inventory\Actions\AdjustInventoryItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * new_weight is the corrected NET weight and is only accepted for a weight correction, so a weight
 * typed next to "Mark lost" is refused instead of silently ignored.
 */
class AdjustStockRequest extends FormRequest
{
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
            'inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'type' => ['required', Rule::in(AdjustInventoryItem::TYPES)],
            'new_weight' => ['nullable', 'required_if:type,weight_correction', 'prohibited_unless:type,weight_correction', 'numeric', 'min:0.001', 'max:9999999'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_weight.required_if' => 'Enter the corrected net weight.',
            'new_weight.prohibited_unless' => 'A weight is only recorded for a weight correction. Clear it or choose "Weight correction".',
        ];
    }
}

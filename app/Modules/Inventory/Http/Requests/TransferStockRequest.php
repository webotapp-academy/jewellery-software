<?php

namespace App\Modules\Inventory\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Field rules only. Whether the piece can move (status, destination differs from where it is) is
 * checked by TransferInventoryItem after it locks the piece.
 */
class TransferStockRequest extends FormRequest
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
            'to_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'to_counter_id' => ['nullable', 'integer', Rule::exists('counters', 'id')->where('branch_id', (int) $this->input('to_branch_id'))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_counter_id.exists' => 'That counter is not in the destination branch.',
            'to_branch_id.exists' => 'Choose an active destination branch.',
        ];
    }
}

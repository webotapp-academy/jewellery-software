<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Inventory\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Registers one physical piece. Purity defaults to the product's purity and, when typed, must match it,
 * because the piece is priced as that product.
 */
class StoreInventoryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('huid'))) {
            $this->merge(['huid' => strtoupper(trim($this->input('huid')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('status', 'active')],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'counter_id' => ['nullable', 'integer', Rule::exists('counters', 'id')->where('branch_id', (int) $this->input('branch_id'))],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'gross_weight' => ['required', 'numeric', 'min:0.001', 'max:9999999'],
            'stone_weight' => ['nullable', 'numeric', 'min:0', 'lte:gross_weight'],
            'diamond_weight' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'purity' => ['nullable', 'string', 'max:20'],
            'huid' => ['nullable', 'string', 'alpha_num:ascii', 'size:6', 'unique:inventory_items,huid', 'unique:hallmark_records,huid'],
            'hallmark_center' => ['nullable', 'string', 'max:255'],
            'hallmark_charge' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'purchase_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'stone_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'diamond_charge' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $purity = $this->input('purity');

                if ($purity === null || $validator->errors()->hasAny(['product_id', 'purity'])) {
                    return;
                }

                $product = Product::find((int) $this->input('product_id'));

                if ($product && $product->purity !== $purity) {
                    $validator->errors()->add('purity', "This product is {$product->purity} {$product->metal_type}; the piece must have the same purity (or leave it as \"Same as product\").");
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stone_weight.lte' => 'Stone weight cannot be more than the gross weight.',
            'counter_id.exists' => 'That counter is not in the selected branch.',
            'huid.size' => 'A BIS HUID is exactly 6 letters or digits.',
            'huid.alpha_num' => 'A BIS HUID is exactly 6 letters or digits.',
            'huid.unique' => 'This HUID is already linked to another piece.',
            'product_id.exists' => 'Choose an active product.',
            'branch_id.exists' => 'Choose an active branch.',
        ];
    }
}

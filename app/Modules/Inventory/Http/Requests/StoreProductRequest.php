<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Inventory\Support\MetalPurities;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:40', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'product_type' => ['required', 'string', 'max:50'],
            'metal_type' => ['required', 'string', Rule::in(MetalPurities::metals())],
            'purity' => ['required', 'string', Rule::in(MetalPurities::purities())],
            'making_charge_type' => ['required', Rule::in(['per_gram', 'percentage', 'fixed'])],
            'making_charge_value' => ['required', 'numeric', 'min:0', Rule::when($this->input('making_charge_type') === 'percentage', ['max:100'], ['max:9999999999'])],
            'wastage_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['metal_type', 'purity'])) {
                    return;
                }

                $metal = (string) $this->input('metal_type');
                $purity = (string) $this->input('purity');

                if (! MetalPurities::isValidPair($metal, $purity)) {
                    $validator->errors()->add('purity', "{$metal} is not sold in {$purity}. Choose one of: ".implode(', ', MetalPurities::puritiesFor($metal)).'.');
                }
            },
        ];
    }
}

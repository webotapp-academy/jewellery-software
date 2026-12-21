<?php

namespace App\Modules\Inventory\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStoneRequest extends FormRequest
{
    /** @var list<string> */
    public const STONE_TYPES = ['Diamond', 'Ruby', 'Emerald', 'Sapphire', 'Other'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['certificate_no', 'certification_lab'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtoupper(trim($this->input($field)))]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stone_type' => ['required', Rule::in(self::STONE_TYPES)],
            'shape' => ['nullable', 'string', 'max:30'],
            'cut' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'string', 'max:20'],
            'clarity' => ['nullable', 'string', 'max:20'],
            'carat_weight' => ['required', 'numeric', 'min:0.001', 'max:9999999'],
            'certificate_no' => [
                'nullable', 'string', 'max:60',
                Rule::unique('diamond_stones', 'certificate_no')->where('certification_lab', $this->input('certification_lab')),
            ],
            'certification_lab' => ['nullable', 'required_with:certificate_no', 'string', 'max:40'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'selling_price' => ['required', 'numeric', 'gte:cost_price', 'max:9999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'certificate_no.unique' => 'A stone with this certificate number from this lab is already in stock.',
            'certification_lab.required_with' => 'Enter the lab that issued the certificate.',
            'selling_price.gte' => 'Selling price cannot be below the cost price.',
        ];
    }
}

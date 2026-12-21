<?php

namespace App\Modules\Purchases\Http\Requests;

use App\Modules\Purchases\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'purchases') already decides who may register suppliers.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * GSTINs are typed in mixed case and with stray spaces; store them in canonical form.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('gstin'))) {
            $this->merge(['gstin' => strtoupper(str_replace(' ', '', $this->input('gstin')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'gstin' => ['nullable', 'string', 'regex:'.Supplier::GSTIN_PATTERN, Rule::unique('suppliers', 'gstin')],
            'address' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', Rule::in(array_keys(Supplier::CATEGORIES))],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'gstin.regex' => 'Enter a valid 15-character GSTIN, for example 27AAACG1234F1Z2.',
            'gstin.unique' => 'A supplier with this GSTIN is already registered.',
            'category.in' => 'Choose a supplier category from the list.',
        ];
    }
}

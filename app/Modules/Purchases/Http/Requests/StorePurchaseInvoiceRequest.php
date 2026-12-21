<?php

namespace App\Modules\Purchases\Http\Requests;

use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\SupplierPayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePurchaseInvoiceRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'purchases') already decides who may record bills.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'bill_date' => ['required', 'date'],
            'metal_type' => ['required', Rule::in(PurchaseInvoice::METALS)],
            'purity' => ['required', 'string', 'max:20'],
            'metal_weight' => ['required', 'numeric', 'min:0', 'max:9999999.999', 'decimal:0,3'],
            'stone_amount' => $money,
            'making_amount' => $money,
            'gst_amount' => $money,
            'total_amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99', 'decimal:0,2'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'lte:total_amount'],
            'payment_method' => [
                Rule::requiredIf(fn (): bool => (float) $this->input('paid_amount') > 0),
                'nullable',
                Rule::in(array_keys(SupplierPayment::METHODS)),
            ],
            'payment_reference' => ['nullable', 'string', 'max:80'],
        ];
    }

    /**
     * The stone, making and GST parts of a bill can't add up to more than the bill itself.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $parts = (float) $this->input('stone_amount') + (float) $this->input('making_amount') + (float) $this->input('gst_amount');

                if (round($parts, 2) > round((float) $this->input('total_amount'), 2)) {
                    $validator->errors()->add('total_amount', 'The total bill must be at least the stone, making and GST amounts added together.');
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
            'paid_amount.lte' => 'The amount paid now can\'t be more than the total bill.',
            'payment_method.required' => 'Choose how the amount paid now was paid.',
            'supplier_id.exists' => 'Choose an active supplier.',
            'branch_id.exists' => 'Choose an active branch.',
            'metal_type.in' => 'Choose a metal from the list.',
        ];
    }
}

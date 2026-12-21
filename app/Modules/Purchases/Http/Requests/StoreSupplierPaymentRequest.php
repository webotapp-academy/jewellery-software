<?php

namespace App\Modules\Purchases\Http\Requests;

use App\Modules\Purchases\Models\SupplierPayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierPaymentRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'purchases') already decides who may pay suppliers.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The cap at the amount due is checked by RecordSupplierPayment after it locks the bill.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'purchase_invoice_id' => ['required', 'integer', 'exists:purchase_invoices,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99', 'decimal:0,2'],
            'method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'reference_no' => ['nullable', 'string', 'max:80'],
            'payment_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method.in' => 'Choose a payment method from the list.',
        ];
    }
}

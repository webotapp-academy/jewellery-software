<?php

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * POS checkout: the bill (as for the preview) plus who sold it and how it was paid.
 */
class CheckoutRequest extends CalculateInvoiceRequest
{
    /** Payment modes the POS offers. */
    public const PAYMENT_METHODS = ['cash', 'upi', 'card', 'bank_transfer'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'salesperson_id' => ['nullable', 'integer', 'exists:users,id'],
            'invoice_type' => ['nullable', Rule::in(['sale', 'credit', 'estimate'])],
            'payment_method' => ['required', Rule::in(self::PAYMENT_METHODS)],
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT],
            'payment_reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

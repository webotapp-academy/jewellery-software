<?php

namespace App\Modules\Schemes\Http\Requests;

use App\Modules\Schemes\Models\SchemeInstallment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayInstallmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The collect form always sends the method the customer paid by, so a receipt never guesses it.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::in(array_keys(SchemeInstallment::METHODS))],
        ];
    }
}

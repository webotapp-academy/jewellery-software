<?php

namespace App\Modules\Crm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustLoyaltyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * earn and redeem take a positive count; adjust takes a signed correction that is not zero.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isAdjust = $this->input('type') === 'adjust';

        return [
            'type' => ['required', Rule::in(['earn', 'redeem', 'adjust'])],
            'points' => $isAdjust
                ? ['required', 'integer', 'between:-1000000,1000000', 'not_in:0']
                : ['required', 'integer', 'min:1', 'max:1000000'],
            'description' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'points.not_in' => 'A correction must add or remove at least one point.',
        ];
    }
}

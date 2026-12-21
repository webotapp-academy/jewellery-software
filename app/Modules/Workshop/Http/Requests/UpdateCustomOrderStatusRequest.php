<?php

namespace App\Modules\Workshop\Http\Requests;

use App\Modules\Workshop\Models\CustomOrder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomOrderStatusRequest extends FormRequest
{
    /**
     * The route's can:module,'custom_orders' middleware covers moving an order along. Cancelling is a
     * cancel like any other, so it also needs manage rights in the module (always granted while role
     * enforcement is off).
     */
    public function authorize(): bool
    {
        return $this->input('status') !== 'cancelled' || $this->user()->can('manage', 'custom_orders');
    }

    /**
     * Which status may follow which is checked by ChangeCustomOrderStatus on the locked row.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(CustomOrder::STATUSES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Choose a status from the list.',
        ];
    }
}

<?php

namespace App\Modules\Workshop\Http\Requests;

use App\Modules\Workshop\Models\RepairJob;
use App\Modules\Workshop\Support\WorkshopRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRepairJobRequest extends FormRequest
{
    /**
     * The route's can:module,'repairs' middleware already decides access.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * paid_amount is the amount received now; it is added to what was already paid. The cap at the
     * balance due and the status order are checked by UpdateRepairJob on the locked row.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(RepairJob::STATUSES)],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:'.WorkshopRules::MAX_AMOUNT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Choose a status from the list.',
            'paid_amount.min' => 'The amount received can\'t be negative.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['paid_amount' => 'amount received'];
    }
}

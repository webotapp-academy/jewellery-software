<?php

namespace App\Modules\Workshop\Http\Requests;

use App\Modules\Workshop\Models\ManufacturingOrder;
use App\Modules\Workshop\Support\WorkshopRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateManufacturingStageRequest extends FormRequest
{
    /**
     * The route's can:module,'manufacturing' middleware already decides access.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The stage order and the issued-weight limit are checked by AdvanceManufacturingStage on the locked row.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stage' => ['required', 'string', Rule::in(ManufacturingOrder::STAGES)],
            'actual_weight' => ['nullable', 'numeric', 'gt:0', 'max:'.WorkshopRules::MAX_WEIGHT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stage.in' => 'Choose a stage from the list.',
        ];
    }
}

<?php

namespace App\Modules\Rates\Http\Requests;

use App\Modules\Rates\Support\LiveMetalRateService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncLiveRatesRequest extends FormRequest
{
    /** The route already carries can:module,'rates'. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'city' => ['nullable', 'string', Rule::in(array_keys(LiveMetalRateService::CITIES))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'city.in' => 'Choose one of the listed market hubs.',
            'branch_id.exists' => 'Choose an active branch, or leave it blank for all branches.',
        ];
    }
}

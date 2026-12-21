<?php

namespace App\Modules\Settings\Http\Requests;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Rates\Support\LiveMetalRateService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    /** The route already carries can:module,'admin'. */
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
            'business_name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'gstin' => ['nullable', 'string', 'max:30'],
            'pan_number' => ['nullable', 'string', 'max:30'],
            'hallmark_center' => ['nullable', 'string', 'max:120'],
            'default_rate_city' => ['nullable', 'string', Rule::in(array_keys(LiveMetalRateService::CITIES))],
            'default_making_type' => ['nullable', 'string', Rule::in(['per_gram', 'percentage', 'fixed'])],
            'default_making_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'default_wastage_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'default_gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'currency_symbol' => ['nullable', 'string', 'max:10'],
            Permissions::SETTING_KEY => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'default_rate_city.in' => 'Choose one of the listed live rate cities.',
            'default_making_type.in' => 'Choose per gram, percentage or fixed as the default making type.',
        ];
    }
}

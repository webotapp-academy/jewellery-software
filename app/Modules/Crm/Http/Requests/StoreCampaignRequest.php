<?php

namespace App\Modules\Crm\Http\Requests;

use App\Modules\Crm\Models\MarketingCampaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'channel' => ['required', Rule::in(MarketingCampaign::CHANNELS)],
            'occasion' => ['required', Rule::in(MarketingCampaign::OCCASIONS)],
            'target_group' => ['required', Rule::in(MarketingCampaign::TARGET_GROUPS)],
            'message' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_group.in' => 'Choose one of the listed audiences.',
            'occasion.in' => 'Choose one of the listed occasions.',
        ];
    }
}

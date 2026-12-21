<?php

namespace App\Modules\Rates\Http\Requests;

use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Rates\Support\MetalPurities;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMetalRateRequest extends FormRequest
{
    /** A new rate more than this many times above (or below 1/this of) the rate in effect is treated as a typo. */
    public const SANITY_FACTOR = 3;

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
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'metal_type' => ['required', 'string', Rule::in(MetalPurities::metals())],
            'purity' => ['required', 'string', Rule::in(MetalPurities::for($this->input('metal_type')))],
            'rate_per_gram' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'effective_at' => ['nullable', 'date', 'after_or_equal:today'],
            'auto_calculate_purities' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'purity.in' => 'Choose a purity that belongs to the selected metal.',
            'effective_at.after_or_equal' => 'The effective date can\'t be in the past. Use today or a later date.',
            'branch_id.exists' => 'Choose an active branch, or leave it blank for all branches.',
        ];
    }

    /**
     * Refuses a rate that is more than 3x, or under a third of, the approved rate in effect for the same
     * metal and purity. With no rate in effect yet, any positive rate is accepted.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $rate = (float) $this->input('rate_per_gram');
                $branchId = $this->filled('branch_id') ? (int) $this->input('branch_id') : null;
                $current = MetalRate::latestRate($this->input('metal_type'), $this->input('purity'), $branchId);

                if ($current <= 0) {
                    return;
                }

                $label = "{$this->input('metal_type')} {$this->input('purity')}";
                $currentText = CurrencyFormatter::inr($current, 2).'/g';

                if ($rate > $current * self::SANITY_FACTOR) {
                    $validator->errors()->add('rate_per_gram', 'This is more than '.self::SANITY_FACTOR."x the {$label} rate in effect ({$currentText}). Check the figure for a typo.");
                } elseif ($rate < $current / self::SANITY_FACTOR) {
                    $validator->errors()->add('rate_per_gram', "This is less than a third of the {$label} rate in effect ({$currentText}). Check the figure for a typo.");
                }
            },
        ];
    }
}

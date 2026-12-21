<?php

namespace App\Modules\OldGold\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An old-gold receipt. applied_rate (24K ₹/g) is optional: left out, today's approved 24K rate is used;
 * typed, it must stay within RegisterOldGoldPurchase::RATE_TOLERANCE of that rate.
 */
class StoreOldGoldPurchaseRequest extends FormRequest
{
    /**
     * Route middleware (can:module,'pos') already decides who may buy old gold.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'item_description' => ['required', 'string', 'max:255'],
            'gross_weight' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'stone_weight' => ['nullable', 'numeric', 'min:0', 'lte:gross_weight'],
            'tested_purity' => ['required', 'string', 'max:20'],
            'purity_pct' => ['required', 'numeric', 'min:1', 'max:100'],
            'applied_rate' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'deduction_pct' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'melting_loss_pct' => ['nullable', 'numeric', 'min:0', 'max:25'],
            'settlement_type' => ['required', Rule::in(['exchange', 'cash', 'bank'])],
            'customer_declaration' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stone_weight.lte' => 'Stone weight can\'t be more than the gross weight.',
        ];
    }
}

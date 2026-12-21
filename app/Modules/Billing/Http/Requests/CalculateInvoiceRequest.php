<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Support\JewelleryPriceCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The bill as the POS sends it, for the /pos/calculate preview. Checkout adds payment fields on top
 * (CheckoutRequest), so the preview and the saved invoice are validated the same way.
 *
 * Stock lines may carry the priced fields too (the browser shows them), but the server ignores them and
 * prices the piece itself; see InvoicePricer.
 */
class CalculateInvoiceRequest extends FormRequest
{
    /** Upper bound for weights in grams; well inside decimal(10,3). */
    protected const MAX_WEIGHT = 99999;

    /** Upper bound for rupee amounts; well inside decimal(14,2). */
    protected const MAX_AMOUNT = 999999999;

    /**
     * Route middleware (can:module,'pos') already decides who may bill.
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
        $amount = ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT];
        $weight = ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_WEIGHT];

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],

            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['array'],
            'items.*.inventory_item_id' => ['nullable', 'integer', 'distinct', 'exists:inventory_items,id'],
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.metal_type' => ['nullable', 'string', Rule::in(['Gold', 'Silver', 'Platinum'])],
            'items.*.purity' => ['nullable', 'string', Rule::in(array_keys(JewelleryPriceCalculator::PURITY_FACTORS))],
            'items.*.gross_weight' => $weight,
            'items.*.stone_weight' => $weight,
            'items.*.net_weight' => $weight,
            'items.*.metal_rate' => $amount,
            'items.*.making_charge_type' => ['nullable', Rule::in(['per_gram', 'percentage', 'fixed'])],
            'items.*.making_charge_rate' => $amount,
            'items.*.wastage_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.stone_charge' => $amount,
            'items.*.diamond_charge' => $amount,
            'items.*.hallmark_charge' => $amount,
            'items.*.other_charge' => $amount,
            'items.*.discount' => $amount,
            'items.*.gst_rate' => ['nullable', 'numeric', 'min:0', 'max:28'],

            'discount_amount' => $amount,
            'gst_type' => ['nullable', Rule::in(['intra', 'inter'])],
            'rounding_mode' => ['nullable', Rule::in(['nearest_rupee', 'nearest_5', 'nearest_10', 'none'])],
            'old_gold_purchase_id' => ['nullable', 'integer', 'exists:old_gold_purchases,id'],
            'advance_adjusted' => $amount,
            'scheme_adjusted' => $amount,
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('items', []) as $index => $item) {
                    if (! is_array($item) || ! empty($item['inventory_item_id'])) {
                        continue;
                    }

                    if ((float) ($item['stone_weight'] ?? 0) > (float) ($item['gross_weight'] ?? 0)) {
                        $validator->errors()->add("items.{$index}.stone_weight", 'Stone weight can\'t be more than the gross weight.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.inventory_item_id' => 'stock piece',
            'items.*.gross_weight' => 'gross weight',
            'items.*.stone_weight' => 'stone weight',
            'items.*.net_weight' => 'net weight',
            'items.*.metal_rate' => 'metal rate',
            'items.*.making_charge_rate' => 'making charge',
            'items.*.discount' => 'line discount',
            'items.*.gst_rate' => 'GST rate',
            'old_gold_purchase_id' => 'old gold receipt',
        ];
    }
}

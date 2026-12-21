<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Testing\TestResponse;

/**
 * Builders for POS bills against the seeded showroom (head office + Bandra, priced stock, two customers).
 */
trait BillingScenarios
{
    protected function user(string $email = 'admin@jewelerp.in'): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    protected function headOffice(): Branch
    {
        return Branch::where('is_head_office', true)->firstOrFail();
    }

    protected function customer(): Customer
    {
        return Customer::orderBy('id')->firstOrFail();
    }

    protected function availablePiece(?Branch $branch = null, int $skip = 0): InventoryItem
    {
        return InventoryItem::with('product')
            ->where('status', 'available')
            ->where('branch_id', ($branch ?? $this->headOffice())->id)
            ->whereHas('product', fn ($query) => $query->where('metal_type', 'Gold'))
            ->orderBy('id')
            ->skip($skip)
            ->firstOrFail();
    }

    /**
     * A stock line as a tampered browser might send it: every priced field is wrong on purpose.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function stockItem(InventoryItem $piece, array $overrides = []): array
    {
        return $overrides + [
            'inventory_item_id' => $piece->id,
            'product_name' => 'Tampered name',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'gross_weight' => 1,
            'stone_weight' => 0,
            'net_weight' => 1,
            'metal_rate' => 1,
            'making_charge_type' => 'fixed',
            'making_charge_rate' => 0,
            'wastage_pct' => 0,
            'stone_charge' => 0,
            'diamond_charge' => 0,
            'hallmark_charge' => 0,
            'other_charge' => 0,
            'discount' => 0,
            'gst_rate' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function customItem(array $overrides = []): array
    {
        return $overrides + [
            'product_name' => 'Custom bangle',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'gross_weight' => 10,
            'stone_weight' => 0,
            'net_weight' => 10,
            'metal_rate' => 7000,
            'making_charge_type' => 'per_gram',
            'making_charge_rate' => 500,
            'wastage_pct' => 0,
            'hallmark_charge' => 45,
            'discount' => 0,
            'gst_rate' => 3,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function checkoutPayload(array $items, array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => $this->headOffice()->id,
            'invoice_type' => 'sale',
            'gst_type' => 'intra',
            'payment_method' => 'cash',
            'paid_amount' => 0,
            'items' => $items,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     */
    protected function checkout(array $items, array $overrides = []): TestResponse
    {
        return $this->from(route('pos.index'))->post(route('pos.store'), $this->checkoutPayload($items, $overrides));
    }

    /**
     * Sells the piece on a new invoice and returns it.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function sell(InventoryItem $piece, array $overrides = []): Invoice
    {
        $this->checkout([$this->stockItem($piece)], $overrides)->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function exchangeReceipt(array $attributes = []): OldGoldPurchase
    {
        static $sequence = 0;
        $sequence++;

        return OldGoldPurchase::create($attributes + [
            'receipt_no' => "OGP-TEST-{$sequence}",
            'branch_id' => $this->headOffice()->id,
            'customer_id' => $this->customer()->id,
            'item_description' => 'Old chain',
            'gross_weight' => 2,
            'stone_weight' => 0,
            'net_weight' => 2,
            'tested_purity' => '22K',
            'purity_pct' => 91.6,
            'fine_gold_weight' => 1.832,
            'applied_rate' => 7000,
            'valuation_amount' => 12000,
            'settlement_type' => 'exchange',
            'customer_declaration' => true,
            'status' => 'approved',
        ]);
    }

    protected function enforceRoles(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
    }
}

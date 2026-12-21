<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalculatePreviewTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->user());
    }

    public function test_preview_total_is_the_total_checkout_saves(): void
    {
        $receipt = $this->exchangeReceipt(['valuation_amount' => 5000]);
        $bill = [
            'branch_id' => $this->headOffice()->id,
            'customer_id' => $receipt->customer_id,
            'items' => [$this->stockItem($this->availablePiece(), ['discount' => 100]), $this->customItem()],
            'discount_amount' => 300,
            'gst_type' => 'inter',
            'rounding_mode' => 'nearest_10',
            'old_gold_purchase_id' => $receipt->id,
            'scheme_adjusted' => 1000,
        ];

        $preview = $this->postJson(route('pos.calculate'), $bill)->assertOk()->json();
        $this->checkout($bill['items'], $bill)->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertEquals($preview['grand_total'], $invoice->grand_total);
        $this->assertEquals($preview['igst_amount'], $invoice->igst_amount);
        $this->assertEquals(5000, $preview['old_gold_deduction']);
    }

    public function test_preview_ignores_the_browser_rate_for_stock_pieces(): void
    {
        $piece = $this->availablePiece();
        $payload = fn (float $rate): array => ['branch_id' => $this->headOffice()->id, 'items' => [$this->stockItem($piece, ['metal_rate' => $rate])]];

        $cheap = $this->postJson(route('pos.calculate'), $payload(1))->assertOk()->json('grand_total');
        $dear = $this->postJson(route('pos.calculate'), $payload(99999))->assertOk()->json('grand_total');

        $this->assertEquals($cheap, $dear);
        $this->assertGreaterThan(1000, $cheap);
    }

    public function test_preview_refuses_what_checkout_would_refuse(): void
    {
        $piece = $this->availablePiece();
        $piece->update(['status' => 'sold']);

        $this->postJson(route('pos.calculate'), ['branch_id' => $this->headOffice()->id, 'items' => [$this->stockItem($piece)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.inventory_item_id');
    }

    public function test_preview_validates_its_fields(): void
    {
        $this->postJson(route('pos.calculate'), ['items' => [$this->customItem(['discount' => -1])], 'gst_type' => 'vat'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['branch_id', 'gst_type', 'items.0.discount']);
    }
}

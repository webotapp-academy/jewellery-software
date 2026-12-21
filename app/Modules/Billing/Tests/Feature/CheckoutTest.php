<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Core\Models\Branch;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\LoyaltyTransaction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->user());
    }

    public function test_stock_piece_is_priced_from_the_piece_product_and_approved_rate(): void
    {
        $piece = $this->availablePiece();

        $this->checkout([$this->stockItem($piece)])->assertSessionHasNoErrors();

        $line = Invoice::latest('id')->firstOrFail()->items()->sole();
        $this->assertSame($piece->product->name, $line->product_name);
        $this->assertEquals(MetalRate::latestRate('Gold', $piece->purity, $piece->branch_id), $line->metal_rate);
        $this->assertEquals($piece->product->making_charge_type, $line->making_charge_type);
        $this->assertEquals($piece->product->making_charge_value, $line->making_charge_rate);
        $this->assertEquals($piece->product->wastage_pct, $line->wastage_pct);
        $this->assertEquals($piece->product->gst_rate, $line->gst_rate);
        $this->assertEquals($piece->gross_weight, $line->gross_weight);
        $this->assertEquals($piece->net_weight, $line->net_weight);
        $this->assertEquals($piece->stone_charge, $line->stone_charge);
        $this->assertSame('sold', $piece->fresh()->status);
        $this->assertSame(1, StockMovement::where('inventory_item_id', $piece->id)->where('type', 'sale')->count());
    }

    public function test_line_discount_on_a_stock_piece_is_kept(): void
    {
        $piece = $this->availablePiece();

        $this->checkout([$this->stockItem($piece, ['discount' => 250])])->assertSessionHasNoErrors();

        $this->assertEquals(250, Invoice::latest('id')->firstOrFail()->items()->sole()->discount);
    }

    public function test_custom_line_keeps_the_typed_values(): void
    {
        $this->checkout([$this->customItem(['metal_rate' => 6500, 'making_charge_rate' => 400, 'gst_rate' => 5])])->assertSessionHasNoErrors();

        $line = Invoice::latest('id')->firstOrFail()->items()->sole();
        $this->assertNull($line->inventory_item_id);
        $this->assertEquals(6500, $line->metal_rate);
        $this->assertEquals(400, $line->making_charge_rate);
        $this->assertEquals(5, $line->gst_rate);
    }

    public function test_a_piece_that_is_not_available_is_refused(): void
    {
        $piece = $this->availablePiece();
        $piece->update(['status' => 'reserved']);
        $invoices = Invoice::count();

        $this->checkout([$this->stockItem($piece)])
            ->assertSessionHasErrors(['items.0.inventory_item_id' => "{$piece->item_code} is reserved, not available for sale."]);

        $this->assertSame($invoices, Invoice::count());
    }

    public function test_submitting_the_same_sale_twice_sells_the_piece_once(): void
    {
        $piece = $this->availablePiece();
        $invoices = Invoice::count();

        $this->checkout([$this->stockItem($piece)])->assertSessionHasNoErrors();
        $this->checkout([$this->stockItem($piece)])->assertSessionHasErrors('items.0.inventory_item_id');

        $this->assertSame($invoices + 1, Invoice::count());
        $this->assertSame(1, StockMovement::where('inventory_item_id', $piece->id)->where('type', 'sale')->count());
    }

    public function test_a_piece_from_another_branch_is_refused(): void
    {
        $bandra = Branch::where('is_head_office', false)->firstOrFail();
        $piece = $this->availablePiece($bandra);

        $this->checkout([$this->stockItem($piece)])
            ->assertSessionHasErrors(['items.0.inventory_item_id' => "{$piece->item_code} is stocked at {$bandra->name}, not at the billing branch."]);

        $this->assertSame('available', $piece->fresh()->status);
    }

    public function test_the_same_piece_twice_on_one_bill_is_refused(): void
    {
        $piece = $this->availablePiece();

        $this->checkout([$this->stockItem($piece), $this->stockItem($piece)])->assertSessionHasErrors('items.1.inventory_item_id');

        $this->assertSame('available', $piece->fresh()->status);
    }

    public function test_a_piece_without_an_approved_rate_is_refused(): void
    {
        $piece = $this->availablePiece();
        MetalRate::where('metal_type', 'Gold')->where('purity', $piece->purity)->update(['status' => 'pending']);

        $this->checkout([$this->stockItem($piece)])->assertSessionHasErrors('items.0.inventory_item_id');

        $this->assertSame('available', $piece->fresh()->status);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidFields(): array
    {
        return [
            'unknown bill type' => [['invoice_type' => 'gift'], 'invoice_type'],
            'unknown GST mode' => [['gst_type' => 'vat'], 'gst_type'],
            'unknown rounding' => [['rounding_mode' => 'nearest_100'], 'rounding_mode'],
            'unknown payment mode' => [['payment_method' => 'crypto'], 'payment_method'],
            'negative paid amount' => [['paid_amount' => -1], 'paid_amount'],
            'negative invoice discount' => [['discount_amount' => -10], 'discount_amount'],
            'negative advance' => [['advance_adjusted' => -10], 'advance_adjusted'],
            'missing customer' => [['customer_id' => 999999], 'customer_id'],
            'missing salesperson' => [['salesperson_id' => 999999], 'salesperson_id'],
            'missing branch' => [['branch_id' => 999999], 'branch_id'],
            'missing old gold receipt' => [['old_gold_purchase_id' => 999999], 'old_gold_purchase_id'],
            'no items' => [['items' => []], 'items'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_bill_fields_are_rejected(array $overrides, string $field): void
    {
        $invoices = Invoice::count();

        $this->checkout([$this->customItem()], $overrides)->assertSessionHasErrors($field);

        $this->assertSame($invoices, Invoice::count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidLines(): array
    {
        return [
            'negative line discount' => [['discount' => -5], 'items.0.discount'],
            'unknown purity' => [['purity' => '99K'], 'items.0.purity'],
            'unknown metal' => [['metal_type' => 'Brass'], 'items.0.metal_type'],
            'unknown making type' => [['making_charge_type' => 'per_piece'], 'items.0.making_charge_type'],
            'negative rate' => [['metal_rate' => -1], 'items.0.metal_rate'],
            'GST above the slab' => [['gst_rate' => 40], 'items.0.gst_rate'],
            'stone heavier than the piece' => [['gross_weight' => 2, 'stone_weight' => 3], 'items.0.stone_weight'],
            'missing stock piece' => [['inventory_item_id' => 999999], 'items.0.inventory_item_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     */
    #[DataProvider('invalidLines')]
    public function test_invalid_line_fields_are_rejected(array $line, string $field): void
    {
        $this->checkout([$this->customItem($line)])->assertSessionHasErrors($field);
    }

    public function test_estimate_records_no_payment_and_keeps_the_piece_in_stock(): void
    {
        $piece = $this->availablePiece();
        $customer = $this->customer();

        $this->checkout([$this->stockItem($piece)], ['invoice_type' => 'estimate', 'customer_id' => $customer->id, 'payment_method' => 'upi', 'paid_amount' => 5000])
            ->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame('estimate', $invoice->status);
        $this->assertEquals(0, $invoice->paid_amount);
        $this->assertEquals(0, $invoice->balance_due);
        $this->assertSame(0, $invoice->payments()->count());
        $this->assertSame('available', $piece->fresh()->status);
        $this->assertSame(0, StockMovement::where('inventory_item_id', $piece->id)->where('type', 'sale')->count());
        $this->assertEquals($customer->loyalty_points, $customer->fresh()->loyalty_points);
        $this->assertEquals($customer->outstanding_balance, $customer->fresh()->outstanding_balance);
    }

    public function test_cash_paid_above_the_bill_is_recorded_as_change(): void
    {
        $total = $this->previewTotal([$this->customItem()]);

        $this->checkout([$this->customItem()], ['payment_method' => 'cash', 'paid_amount' => $total + 500])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Return change of ₹500.00'));

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertEquals($total, $invoice->paid_amount);
        $this->assertEquals(0, $invoice->balance_due);
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals($total, InvoicePayment::where('invoice_id', $invoice->id)->sole()->amount);
    }

    public function test_card_or_upi_paid_above_the_bill_is_refused(): void
    {
        $piece = $this->availablePiece();
        $total = $this->previewTotal([$this->stockItem($piece)]);

        $this->checkout([$this->stockItem($piece)], ['payment_method' => 'upi', 'paid_amount' => $total + 1])
            ->assertSessionHasErrors('paid_amount');

        $this->assertSame('available', $piece->fresh()->status);
    }

    public function test_part_payment_adds_the_balance_and_loyalty_once(): void
    {
        $customer = $this->customer();
        $total = $this->previewTotal([$this->customItem()]);

        $this->checkout([$this->customItem()], ['customer_id' => $customer->id, 'payment_method' => 'upi', 'paid_amount' => 1000])
            ->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->firstOrFail();
        $points = (int) floor($total / 500);
        $this->assertSame('partial', $invoice->status);
        $this->assertEquals($total - 1000, $invoice->balance_due);
        $this->assertEquals($customer->outstanding_balance + $total - 1000, $customer->fresh()->outstanding_balance);
        $this->assertSame($customer->loyalty_points + $points, $customer->fresh()->loyalty_points);
        $this->assertSame(1, LoyaltyTransaction::where('reference', $invoice->invoice_no)->count());
    }

    public function test_old_gold_receipt_is_deducted_at_its_valuation_and_used_up(): void
    {
        $receipt = $this->exchangeReceipt(['valuation_amount' => 12000]);
        $payload = ['customer_id' => $receipt->customer_id, 'old_gold_purchase_id' => $receipt->id, 'old_gold_deduction' => 99999];

        $this->checkout([$this->customItem()], $payload)->assertSessionHasNoErrors();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertEquals(12000, $invoice->old_gold_deduction);
        $this->assertSame($invoice->id, $receipt->fresh()->invoice_id);

        $this->checkout([$this->customItem()], $payload)
            ->assertSessionHasErrors(['old_gold_purchase_id' => "Old gold receipt {$receipt->receipt_no} was already adjusted on another invoice."]);
    }

    public function test_exchange_receipt_sent_to_the_refinery_can_be_adjusted_again_once_its_invoice_is_cancelled(): void
    {
        $receipt = $this->exchangeReceipt(['valuation_amount' => 12000]);
        $payload = ['customer_id' => $receipt->customer_id, 'old_gold_purchase_id' => $receipt->id];
        $this->checkout([$this->customItem()], $payload)->assertSessionHasNoErrors();
        $first = Invoice::latest('id')->firstOrFail();

        $this->post(route('old_gold.refinery', $receipt), ['refinery_name' => 'MMTC-PAMP'])->assertSessionHasNoErrors();
        $this->post(route('pos.cancel', $first))->assertSessionHasNoErrors();
        $this->assertSame('refinery_transferred', $receipt->fresh()->status);
        $this->assertNull($receipt->fresh()->invoice_id);

        $this->get(route('pos.index'))->assertOk()
            ->assertViewHas('oldGoldAvailable', fn ($receipts): bool => $receipts->contains('id', $receipt->id));

        $this->checkout([$this->customItem()], $payload)->assertSessionHasNoErrors();

        $second = Invoice::latest('id')->firstOrFail();
        $this->assertEquals(12000, $second->old_gold_deduction);
        $this->assertSame($second->id, $receipt->fresh()->invoice_id);

        $this->checkout([$this->customItem()], $payload)
            ->assertSessionHasErrors(['old_gold_purchase_id' => "Old gold receipt {$receipt->receipt_no} was already adjusted on another invoice."]);
    }

    public function test_free_typed_old_gold_amount_is_ignored(): void
    {
        $this->checkout([$this->customItem()], ['old_gold_deduction' => 50000])->assertSessionHasNoErrors();

        $this->assertEquals(0, Invoice::latest('id')->firstOrFail()->old_gold_deduction);
    }

    public function test_estimate_does_not_use_up_the_old_gold_receipt(): void
    {
        $receipt = $this->exchangeReceipt();

        $this->checkout([$this->customItem()], ['invoice_type' => 'estimate', 'customer_id' => $receipt->customer_id, 'old_gold_purchase_id' => $receipt->id])
            ->assertSessionHasNoErrors();

        $this->assertNull($receipt->fresh()->invoice_id);
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function unusableReceipts(): array
    {
        return [
            'pending approval' => [['status' => 'pending_approval'], false],
            'rejected' => [['status' => 'rejected'], false],
            'melted' => [['status' => 'melted'], false],
            'settled in cash' => [['settlement_type' => 'cash'], false],
            'walk-in receipt on a customer bill' => [['customer_id' => null], false],
            'customer receipt on a walk-in bill' => [[], true],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('unusableReceipts')]
    public function test_unusable_old_gold_receipt_is_refused(array $attributes, bool $walkInBill): void
    {
        $receipt = $this->exchangeReceipt($attributes);

        $this->checkout([$this->customItem()], [
            'customer_id' => $walkInBill ? null : $this->customer()->id,
            'old_gold_purchase_id' => $receipt->id,
        ])->assertSessionHasErrors('old_gold_purchase_id');

        $this->assertNull($receipt->fresh()->invoice_id);
    }

    public function test_receipt_of_another_customer_is_refused(): void
    {
        $other = Customer::where('id', '!=', $this->customer()->id)->firstOrFail();
        $receipt = $this->exchangeReceipt(['customer_id' => $other->id]);

        $this->checkout([$this->customItem()], ['customer_id' => $this->customer()->id, 'old_gold_purchase_id' => $receipt->id])
            ->assertSessionHasErrors('old_gold_purchase_id');
    }

    public function test_adjustments_larger_than_the_bill_are_refused(): void
    {
        $receipt = $this->exchangeReceipt(['valuation_amount' => 10000000]);

        $this->checkout([$this->customItem()], ['customer_id' => $receipt->customer_id, 'old_gold_purchase_id' => $receipt->id])
            ->assertSessionHasErrors('adjustments');

        $this->assertNull($receipt->fresh()->invoice_id);
    }

    public function test_invoice_number_steps_past_a_number_already_taken(): void
    {
        $next = (Invoice::max('id') ?? 0) + 2;
        $taken = 'INV-'.date('Y').'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        Invoice::create(['invoice_no' => $taken, 'branch_id' => $this->headOffice()->id, 'billed_at' => now(), 'status' => 'estimate', 'invoice_type' => 'estimate']);

        $this->checkout([$this->customItem()])->assertSessionHasNoErrors();

        $this->assertSame('INV-'.date('Y').'-'.str_pad((string) ($next + 1), 4, '0', STR_PAD_LEFT), Invoice::latest('id')->firstOrFail()->invoice_no);
    }

    public function test_credit_sale_is_accepted_as_a_sale(): void
    {
        $piece = $this->availablePiece();

        $this->checkout([$this->stockItem($piece)], ['invoice_type' => 'credit', 'customer_id' => $this->customer()->id])->assertSessionHasNoErrors();

        $this->assertSame('credit', Invoice::latest('id')->firstOrFail()->status);
        $this->assertSame('sold', $piece->fresh()->status);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function previewTotal(array $items): float
    {
        return (float) $this->postJson(route('pos.calculate'), ['branch_id' => $this->headOffice()->id, 'items' => $items])
            ->assertOk()
            ->json('grand_total');
    }
}

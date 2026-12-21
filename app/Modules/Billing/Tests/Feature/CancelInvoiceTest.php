<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Models\InvoiceModification;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Crm\Models\LoyaltyTransaction;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CancelInvoiceTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->user());
    }

    public function test_cancel_restores_stock_and_reverses_the_customer(): void
    {
        $piece = $this->availablePiece();
        $customer = $this->customer();
        $receipt = $this->exchangeReceipt(['valuation_amount' => 5000]);
        $invoice = $this->sell($piece, ['customer_id' => $customer->id, 'payment_method' => 'upi', 'paid_amount' => 1000, 'old_gold_purchase_id' => $receipt->id]);
        $this->assertSame($invoice->id, $receipt->fresh()->invoice_id);

        $this->from(route('pos.invoices'))->post(route('pos.cancel', $invoice), ['reason' => 'Customer changed mind'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pos.invoices'));

        $invoice->refresh();
        $this->assertSame('cancelled', $invoice->status);
        $this->assertEquals(0, $invoice->balance_due);
        $this->assertSame('available', $piece->fresh()->status);
        $this->assertSame(1, StockMovement::where('inventory_item_id', $piece->id)->where('type', 'sale_cancelled')->count());
        $this->assertEquals($customer->outstanding_balance, $customer->fresh()->outstanding_balance);
        $this->assertSame($customer->loyalty_points, $customer->fresh()->loyalty_points);
        $this->assertSame(0, (int) LoyaltyTransaction::where('reference', $invoice->invoice_no)->sum('points'));
        $this->assertNull($receipt->fresh()->invoice_id);
        $this->assertStringStartsWith('Customer changed mind', InvoiceModification::where('invoice_id', $invoice->id)->where('action', 'cancelled')->sole()->details);
        $this->assertTrue(ActivityLog::where('action', 'cancel')->where('subject_id', $invoice->id)->exists());
    }

    public function test_second_cancel_is_refused_and_changes_nothing(): void
    {
        $piece = $this->availablePiece();
        $customer = $this->customer();
        $invoice = $this->sell($piece, ['customer_id' => $customer->id]);
        $this->post(route('pos.cancel', $invoice))->assertSessionHasNoErrors();
        $pointsAfterFirstCancel = $customer->fresh()->loyalty_points;

        $this->post(route('pos.cancel', $invoice))->assertSessionHasErrors(['cancel' => "{$invoice->invoice_no} is already cancelled."]);

        $this->assertSame(1, StockMovement::where('inventory_item_id', $piece->id)->where('type', 'sale_cancelled')->count());
        $this->assertSame($pointsAfterFirstCancel, $customer->fresh()->loyalty_points);
    }

    public function test_piece_sold_again_elsewhere_is_left_with_its_new_sale(): void
    {
        $piece = $this->availablePiece();
        $first = $this->sell($piece);
        $piece->refresh()->update(['status' => 'available']);
        $this->sell($piece);

        $this->post(route('pos.cancel', $first))->assertSessionHasNoErrors();

        $this->assertSame('sold', $piece->fresh()->status);
        $this->assertSame(0, StockMovement::where('inventory_item_id', $piece->id)->where('type', 'sale_cancelled')->count());
    }

    public function test_piece_marked_damaged_since_the_sale_stays_damaged(): void
    {
        $piece = $this->availablePiece();
        $invoice = $this->sell($piece);
        $piece->update(['status' => 'damaged']);

        $this->post(route('pos.cancel', $invoice))->assertSessionHasNoErrors();

        $this->assertSame('damaged', $piece->fresh()->status);
    }

    public function test_estimate_cannot_be_cancelled(): void
    {
        $invoice = $this->sell($this->availablePiece(), ['invoice_type' => 'estimate']);

        $this->post(route('pos.cancel', $invoice))->assertSessionHasErrors('cancel');

        $this->assertSame('estimate', $invoice->fresh()->status);
    }

    public function test_returned_invoice_cannot_be_cancelled(): void
    {
        $invoice = $this->sell($this->availablePiece());
        $invoice->update(['status' => 'returned']);

        $this->post(route('pos.cancel', $invoice))->assertSessionHasErrors('cancel');

        $this->assertSame('returned', $invoice->fresh()->status);
    }

    public function test_pending_return_blocks_the_cancel(): void
    {
        $invoice = $this->sell($this->availablePiece());
        SalesReturn::create(['return_no' => 'RET-PEND01', 'invoice_id' => $invoice->id, 'branch_id' => $invoice->branch_id, 'reason' => 'Size', 'status' => 'pending_approval']);

        $this->post(route('pos.cancel', $invoice))->assertSessionHasErrors('cancel');

        $this->assertNotSame('cancelled', $invoice->fresh()->status);
    }

    public function test_loyalty_already_redeemed_is_not_taken_below_zero(): void
    {
        $customer = $this->customer();
        $invoice = $this->sell($this->availablePiece(), ['customer_id' => $customer->id]);
        $customer->update(['loyalty_points' => 0]);

        $this->post(route('pos.cancel', $invoice))->assertSessionHasNoErrors();

        $this->assertSame(0, $customer->fresh()->loyalty_points);
    }

    public function test_invoice_list_offers_cancel_and_delete_only_where_allowed(): void
    {
        $sale = $this->sell($this->availablePiece());
        $estimate = $this->sell($this->availablePiece(skip: 1), ['invoice_type' => 'estimate']);
        $cancelled = $this->sell($this->availablePiece(skip: 2));
        $this->post(route('pos.cancel', $cancelled))->assertSessionHasNoErrors();

        $action = fn (string $url): string => 'action="'.$url.'"';

        $this->get(route('pos.invoices'))
            ->assertOk()
            ->assertSee($action(route('pos.cancel', $sale)), false)
            ->assertDontSee($action(route('pos.invoices.destroy', $sale)), false)
            ->assertDontSee($action(route('pos.cancel', $estimate)), false)
            ->assertSee($action(route('pos.invoices.destroy', $estimate)), false)
            ->assertDontSee($action(route('pos.cancel', $cancelled)), false)
            ->assertSee($action(route('pos.invoices.destroy', $cancelled)), false);
    }

    public function test_cashier_sees_no_cancel_or_delete_when_roles_are_enforced(): void
    {
        $this->sell($this->availablePiece());
        $this->enforceRoles();

        $this->actingAs($this->user('cashier@jewelerp.in'))
            ->get(route('pos.invoices'))
            ->assertOk()
            ->assertDontSee('/cancel"', false)
            ->assertDontSee('name="_method" value="DELETE"', false);
    }
}

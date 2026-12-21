<?php

namespace App\Modules\Billing\Tests\Feature;

use App\Modules\Billing\Actions\DecideSalesReturn;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Crm\Models\LoyaltyTransaction;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalesReturnTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    private InventoryItem $piece;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->user());
        $this->piece = $this->availablePiece();
        $this->invoice = $this->sell($this->piece);
    }

    public function test_manager_return_is_approved_and_restores_the_piece(): void
    {
        $this->storeReturn()->assertSessionHasNoErrors();

        $return = SalesReturn::latest('id')->firstOrFail();
        $this->assertSame('approved', $return->status);
        $this->assertSame($this->user()->id, $return->approved_by);
        $this->assertSame('returned', $this->invoice->fresh()->status);
        $this->assertSame('available', $this->piece->fresh()->status);
        $this->assertSame(1, StockMovement::where('inventory_item_id', $this->piece->id)->where('type', 'return_in')->count());
        $this->assertFalse(ApprovalRequest::whereMorphedTo('subject', SalesReturn::class)->exists());
    }

    public function test_cashier_return_waits_for_approval(): void
    {
        $this->enforceRoles();
        $cashier = $this->user('cashier@jewelerp.in');

        $this->actingAs($cashier)->storeReturn()->assertSessionHasNoErrors();

        $return = SalesReturn::latest('id')->firstOrFail();
        $this->assertSame('pending_approval', $return->status);
        $this->assertSame('sold', $this->piece->fresh()->status);
        $this->assertNotSame('returned', $this->invoice->fresh()->status);
        $this->assertDatabaseHas('approval_requests', [
            'subject_type' => Relation::getMorphAlias(SalesReturn::class),
            'subject_id' => $return->id,
            'requested_by' => $cashier->id,
            'status' => 'pending',
        ]);
    }

    public function test_approving_a_pending_return_applies_it_once(): void
    {
        $return = $this->pendingReturn();
        $request = new ApprovalRequest(['subject_id' => $return->id]);

        app(DecideSalesReturn::class)->decide($request, true, $this->user('manager@jewelerp.in'));

        $this->assertSame('approved', $return->fresh()->status);
        $this->assertSame('returned', $this->invoice->fresh()->status);
        $this->assertSame('available', $this->piece->fresh()->status);

        $this->expectException(ValidationException::class);
        app(DecideSalesReturn::class)->decide($request, true, $this->user('manager@jewelerp.in'));
    }

    public function test_rejecting_a_pending_return_leaves_the_sale_alone(): void
    {
        $return = $this->pendingReturn();

        app(DecideSalesReturn::class)->decide(new ApprovalRequest(['subject_id' => $return->id]), false, $this->user('manager@jewelerp.in'));

        $this->assertSame('rejected', $return->fresh()->status);
        $this->assertSame('sold', $this->piece->fresh()->status);
        $this->assertNotSame('returned', $this->invoice->fresh()->status);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'refund above the return value' => [['return_value' => 1000, 'refund_amount' => 1500], 'refund_amount'],
            'unknown return type' => [['return_type' => 'swap'], 'return_type'],
            'negative weight' => [['return_weight' => -1], 'return_weight'],
            'condition too long' => [['condition' => str_repeat('x', 31)], 'condition'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidAmounts')]
    public function test_invalid_return_fields_are_rejected(array $overrides, string $field): void
    {
        $this->storeReturn($overrides)->assertSessionHasErrors($field);

        $this->assertSame(0, SalesReturn::where('invoice_id', $this->invoice->id)->count());
    }

    public function test_return_value_above_the_invoice_total_is_refused(): void
    {
        $value = (float) $this->invoice->grand_total + 1;

        $this->storeReturn(['return_value' => $value, 'refund_amount' => $value])->assertSessionHasErrors('return_value');
    }

    public function test_partial_return_on_an_invoice_with_several_pieces_is_refused(): void
    {
        $ring = $this->availablePiece();
        $chain = $this->availablePiece(skip: 1);
        $this->checkout([$this->stockItem($ring), $this->stockItem($chain)])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->firstOrFail();

        $this->storeReturn(['invoice_id' => $invoice->id, 'return_value' => 1000, 'refund_amount' => 900])
            ->assertSessionHasErrors(['return_value' => 'A return covers the whole invoice and puts all its pieces back in stock. Enter the full invoice total, or cancel and re-bill the pieces the customer keeps.']);

        $this->assertSame(0, SalesReturn::where('invoice_id', $invoice->id)->count());
        $this->assertSame('sold', $ring->fresh()->status);
        $this->assertSame('sold', $chain->fresh()->status);

        $total = (float) $invoice->grand_total;
        $this->storeReturn(['invoice_id' => $invoice->id, 'return_value' => $total, 'refund_amount' => $total])->assertSessionHasNoErrors();

        $this->assertSame('available', $ring->fresh()->status);
        $this->assertSame('available', $chain->fresh()->status);
    }

    public function test_approved_return_reverses_the_customer_balance_and_loyalty(): void
    {
        $customer = $this->customer();
        $invoice = $this->sell($this->availablePiece(), ['customer_id' => $customer->id]);
        $this->assertGreaterThan(0, (float) $invoice->balance_due);
        $this->assertGreaterThan(0, (int) LoyaltyTransaction::where('reference', $invoice->invoice_no)->sum('points'));

        $this->storeReturn(['invoice_id' => $invoice->id])->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('returned', $invoice->status);
        $this->assertEquals(0, $invoice->balance_due);
        $this->assertEquals($customer->outstanding_balance, $customer->fresh()->outstanding_balance);
        $this->assertSame($customer->loyalty_points, $customer->fresh()->loyalty_points);
        $this->assertSame(0, (int) LoyaltyTransaction::where('reference', $invoice->invoice_no)->sum('points'));
        $this->assertTrue(LoyaltyTransaction::where('reference', $invoice->invoice_no)->where('description', "Reversed: invoice {$invoice->invoice_no} returned")->exists());
    }

    public function test_approving_a_pending_return_reverses_the_customer_once_and_blocks_a_cancel(): void
    {
        $customer = $this->customer();
        $this->invoice = $this->sell($this->availablePiece(), ['customer_id' => $customer->id]);
        $return = $this->pendingReturn();

        app(DecideSalesReturn::class)->decide(new ApprovalRequest(['subject_id' => $return->id]), true, $this->user('manager@jewelerp.in'));

        $this->assertEquals(0, $this->invoice->fresh()->balance_due);
        $this->assertEquals($customer->outstanding_balance, $customer->fresh()->outstanding_balance);
        $this->assertSame($customer->loyalty_points, $customer->fresh()->loyalty_points);

        $this->post(route('pos.cancel', $this->invoice))->assertSessionHasErrors('cancel');

        $this->assertSame('returned', $this->invoice->fresh()->status);
        $this->assertEquals($customer->outstanding_balance, $customer->fresh()->outstanding_balance);
        $this->assertSame($customer->loyalty_points, $customer->fresh()->loyalty_points);
        $this->assertSame(1, LoyaltyTransaction::where('reference', $this->invoice->invoice_no)->where('points', '<', 0)->count());
    }

    public function test_cancelled_invoice_cannot_be_returned(): void
    {
        $this->post(route('pos.cancel', $this->invoice))->assertSessionHasNoErrors();

        $this->storeReturn()->assertSessionHasErrors(['invoice_id' => "{$this->invoice->invoice_no} is cancelled, so it can't be returned."]);
    }

    public function test_estimate_cannot_be_returned(): void
    {
        $estimate = $this->sell($this->availablePiece(), ['invoice_type' => 'estimate']);

        $this->storeReturn(['invoice_id' => $estimate->id])->assertSessionHasErrors('invoice_id');
    }

    public function test_second_active_return_is_refused_but_a_rejected_one_does_not_count(): void
    {
        $return = $this->pendingReturn();

        $this->storeReturn()->assertSessionHasErrors('invoice_id');

        $return->update(['status' => 'rejected']);
        $this->storeReturn()->assertSessionHasNoErrors();
        $this->assertSame(1, SalesReturn::where('invoice_id', $this->invoice->id)->where('status', 'approved')->count());
    }

    public function test_deleting_a_pending_return_withdraws_its_request(): void
    {
        $this->enforceRoles();
        $this->actingAs($this->user('cashier@jewelerp.in'))->storeReturn()->assertSessionHasNoErrors();
        $return = SalesReturn::latest('id')->firstOrFail();

        $this->actingAs($this->user())->delete(route('pos.returns.destroy', $return))->assertSessionHasNoErrors();

        $this->assertModelMissing($return);
        $this->assertDatabaseHas('approval_requests', ['subject_type' => Relation::getMorphAlias(SalesReturn::class), 'subject_id' => $return->id, 'status' => 'rejected']);
    }

    public function test_approved_return_cannot_be_deleted(): void
    {
        $this->storeReturn()->assertSessionHasNoErrors();
        $return = SalesReturn::latest('id')->firstOrFail();

        $this->delete(route('pos.returns.destroy', $return))->assertSessionHasErrors('delete');

        $this->assertModelExists($return);
    }

    public function test_rejected_return_can_be_deleted(): void
    {
        $return = $this->pendingReturn();
        $return->update(['status' => 'rejected']);

        $this->delete(route('pos.returns.destroy', $return))->assertSessionHasNoErrors();

        $this->assertModelMissing($return);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeReturn(array $overrides = []): TestResponse
    {
        return $this->from(route('pos.invoices'))->post(route('pos.returns.store'), $overrides + [
            'invoice_id' => $this->invoice->id,
            'return_type' => 'refund',
            'return_weight' => 5,
            'tested_purity' => '22K',
            'return_value' => 1000,
            'refund_amount' => 900,
            'condition' => 'Good / Intact',
            'reason' => 'Size mismatch',
        ]);
    }

    private function pendingReturn(): SalesReturn
    {
        return SalesReturn::create([
            'return_no' => 'RET-PEND'.SalesReturn::count(),
            'invoice_id' => $this->invoice->id,
            'branch_id' => $this->invoice->branch_id,
            'return_value' => 1000,
            'refund_amount' => 900,
            'reason' => 'Size mismatch',
            'status' => 'pending_approval',
        ]);
    }
}

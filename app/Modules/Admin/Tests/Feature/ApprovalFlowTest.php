<?php

namespace App\Modules\Admin\Tests\Feature;

use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Billing\Tests\Feature\BillingScenarios;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * End to end through the approvals screen with the real domain handlers: a record raised by one person
 * is decided by a manager, and the decision lands on the record itself.
 */
class ApprovalFlowTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->enforceRoles();
    }

    public function test_approving_a_cashiers_sales_return_restores_the_piece(): void
    {
        $piece = $this->availablePiece();
        $invoice = $this->actingAs($this->user())->sell($piece);

        $this->actingAs($this->user('cashier@jewelerp.in'))->post(route('pos.returns.store'), $this->returnPayload($invoice->id))->assertSessionHasNoErrors();
        $return = SalesReturn::latest('id')->firstOrFail();
        $this->assertSame('pending_approval', $return->status);
        $this->assertSame('sold', $piece->fresh()->status);

        $this->decideAsManager($return, 'approved')->assertSessionHasNoErrors();

        $this->assertSame('approved', $return->fresh()->status);
        $this->assertSame('returned', $invoice->fresh()->status);
        $this->assertSame('available', $piece->fresh()->status);
    }

    public function test_rejecting_a_sales_return_leaves_the_sale_alone(): void
    {
        $piece = $this->availablePiece();
        $invoice = $this->actingAs($this->user())->sell($piece);
        $this->actingAs($this->user('cashier@jewelerp.in'))->post(route('pos.returns.store'), $this->returnPayload($invoice->id))->assertSessionHasNoErrors();
        $return = SalesReturn::latest('id')->firstOrFail();

        $this->decideAsManager($return, 'rejected')->assertSessionHasNoErrors();

        $this->assertSame('rejected', $return->fresh()->status);
        $this->assertNotSame('returned', $invoice->fresh()->status);
        $this->assertSame('sold', $piece->fresh()->status);
    }

    public function test_approving_a_cashiers_old_gold_receipt_makes_it_usable(): void
    {
        $this->actingAs($this->user('cashier@jewelerp.in'))->post(route('old_gold.store'), [
            'branch_id' => $this->headOffice()->id,
            'customer_id' => $this->customer()->id,
            'item_description' => 'Old 22K bangle',
            'gross_weight' => 10,
            'stone_weight' => 0,
            'tested_purity' => '22K',
            'purity_pct' => 91.6,
            'deduction_pct' => 2,
            'melting_loss_pct' => 1,
            'settlement_type' => 'exchange',
            'customer_declaration' => '1',
        ])->assertSessionHasNoErrors();
        $receipt = OldGoldPurchase::latest('id')->firstOrFail();
        $this->assertSame('pending_approval', $receipt->status);

        $this->decideAsManager($receipt, 'approved')->assertSessionHasNoErrors();

        $this->assertSame('approved', $receipt->fresh()->status);
    }

    public function test_a_held_rate_jump_is_published_only_when_someone_else_approves_it(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'groww.in/gold-rates/*' => Http::response('<script id="__NEXT_DATA__" type="application/json">'.json_encode(['props' => ['pageProps' => ['goldRateData' => ['physicalGoldRate' => ['guwahati' => ['price' => ['TWENTY_FOUR' => 13000, 'TWENTY_TWO' => 11917.1, 'EIGHTEEN' => 9750]]]]]]]).'</script>'),
            '*' => Http::response([], 500),
        ]);
        $admin = $this->user();
        $before = MetalRate::latestRate('Gold', '24K');

        $this->actingAs($admin)->post(route('rates.sync'), ['city' => 'guwahati'])->assertSessionHasNoErrors();
        $held = MetalRate::where('metal_type', 'Gold')->where('purity', '24K')->where('status', 'pending')->latest('id')->firstOrFail();
        $request = $this->requestFor($held);
        $this->assertSame($admin->id, (int) $request->requested_by);

        $this->actingAs($admin)->post(route('admin.approvals.decide', $request), ['status' => 'approved'])->assertSessionHasErrors('approval');
        $this->assertEqualsWithDelta($before, MetalRate::latestRate('Gold', '24K'), 0.001);

        $this->decideAsManager($held, 'approved')->assertSessionHasNoErrors();

        $this->assertSame('approved', $held->fresh()->status);
        $this->assertEqualsWithDelta(13000, MetalRate::latestRate('Gold', '24K'), 0.001);
    }

    private function decideAsManager(SalesReturn|OldGoldPurchase|MetalRate $subject, string $status): TestResponse
    {
        return $this->actingAs($this->user('manager@jewelerp.in'))
            ->from(route('admin.security'))
            ->post(route('admin.approvals.decide', $this->requestFor($subject)), ['status' => $status]);
    }

    private function requestFor(SalesReturn|OldGoldPurchase|MetalRate $subject): ApprovalRequest
    {
        return ApprovalRequest::whereMorphedTo('subject', $subject::class)->where('subject_id', $subject->id)->where('status', 'pending')->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function returnPayload(int $invoiceId): array
    {
        return [
            'invoice_id' => $invoiceId,
            'return_type' => 'refund',
            'return_weight' => 5,
            'tested_purity' => '22K',
            'return_value' => 1000,
            'refund_amount' => 900,
            'condition' => 'Good / Intact',
            'reason' => 'Size mismatch',
        ];
    }
}

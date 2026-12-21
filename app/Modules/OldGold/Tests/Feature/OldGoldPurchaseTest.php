<?php

namespace App\Modules\OldGold\Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Tests\Feature\BillingScenarios;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\OldGold\Actions\DecideOldGoldPurchase;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OldGoldPurchaseTest extends TestCase
{
    use BillingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->user());
    }

    public function test_receipt_without_a_typed_rate_uses_the_approved_24k_rate(): void
    {
        $rate = MetalRate::latestRate('Gold', '24K', $this->headOffice()->id);

        $this->storeReceipt(['applied_rate' => null])->assertSessionHasNoErrors();

        $record = OldGoldPurchase::latest('id')->firstOrFail();
        $this->assertEquals($rate, $record->applied_rate);
        $this->assertSame('approved', $record->status);
        $this->assertSame($this->user()->id, $record->approved_by);
        $this->assertTrue(ActivityLog::where('module', 'OldGold')->where('action', 'create')->where('subject_id', $record->id)->exists());
    }

    public function test_typed_rate_within_the_tolerance_is_kept(): void
    {
        $typed = round(MetalRate::latestRate('Gold', '24K', $this->headOffice()->id) * 0.9, 2);

        $this->storeReceipt(['applied_rate' => $typed])->assertSessionHasNoErrors();

        $this->assertEquals($typed, OldGoldPurchase::latest('id')->firstOrFail()->applied_rate);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function outOfRangeRates(): array
    {
        return ['far below' => [0.5], 'far above' => [1.25]];
    }

    #[DataProvider('outOfRangeRates')]
    public function test_typed_rate_far_from_the_approved_rate_is_refused(float $factor): void
    {
        $count = OldGoldPurchase::count();
        $typed = round(MetalRate::latestRate('Gold', '24K', $this->headOffice()->id) * $factor, 2);

        $this->storeReceipt(['applied_rate' => $typed])->assertSessionHasErrors('applied_rate');

        $this->assertSame($count, OldGoldPurchase::count());
    }

    public function test_receipt_is_refused_without_an_approved_24k_rate(): void
    {
        MetalRate::where('metal_type', 'Gold')->where('purity', '24K')->update(['status' => 'pending']);

        $this->storeReceipt()->assertSessionHasErrors('applied_rate');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReceipts(): array
    {
        return [
            'stone heavier than the gold' => [['gross_weight' => 5, 'stone_weight' => 6], 'stone_weight'],
            'zero rate' => [['applied_rate' => 0], 'applied_rate'],
            'purity above 100' => [['purity_pct' => 101], 'purity_pct'],
            'unknown settlement' => [['settlement_type' => 'barter'], 'settlement_type'],
            'no declaration' => [['customer_declaration' => null], 'customer_declaration'],
            'missing customer' => [['customer_id' => 999999], 'customer_id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidReceipts')]
    public function test_invalid_receipts_are_rejected(array $overrides, string $field): void
    {
        $this->storeReceipt($overrides)->assertSessionHasErrors($field);
    }

    public function test_cashier_receipt_waits_for_approval(): void
    {
        $this->enforceRoles();
        $cashier = $this->user('cashier@jewelerp.in');

        $this->actingAs($cashier)->storeReceipt()->assertSessionHasNoErrors();

        $record = OldGoldPurchase::latest('id')->firstOrFail();
        $this->assertSame('pending_approval', $record->status);
        $this->assertNull($record->approved_by);
        $this->assertDatabaseHas('approval_requests', [
            'type' => 'old_gold_purchase',
            'subject_type' => Relation::getMorphAlias(OldGoldPurchase::class),
            'subject_id' => $record->id,
            'requested_by' => $cashier->id,
            'status' => 'pending',
        ]);
    }

    public function test_decision_is_applied_once(): void
    {
        $record = $this->exchangeReceipt(['status' => 'pending_approval']);
        $request = new ApprovalRequest(['subject_id' => $record->id]);
        $manager = $this->user('manager@jewelerp.in');

        app(DecideOldGoldPurchase::class)->decide($request, true, $manager);

        $this->assertSame('approved', $record->fresh()->status);
        $this->assertSame($manager->id, $record->fresh()->approved_by);

        $this->expectException(ValidationException::class);
        app(DecideOldGoldPurchase::class)->decide($request, false, $manager);
    }

    public function test_rejected_receipt_cannot_be_used_or_sent(): void
    {
        $record = $this->exchangeReceipt(['status' => 'pending_approval']);

        app(DecideOldGoldPurchase::class)->decide(new ApprovalRequest(['subject_id' => $record->id]), false, $this->user('manager@jewelerp.in'));

        $this->assertSame('rejected', $record->fresh()->status);
        $this->sendToRefinery($record)->assertSessionHasErrors('refinery');
    }

    public function test_approved_receipt_goes_to_the_refinery_once(): void
    {
        $record = $this->exchangeReceipt();

        $this->sendToRefinery($record)->assertSessionHasNoErrors();

        $record->refresh();
        $this->assertSame('refinery_transferred', $record->status);
        $this->assertSame('MMTC-PAMP', $record->refinery_name);
        $this->assertNotNull($record->refinery_transfer_date);
        $this->assertTrue(ActivityLog::where('action', 'refinery_transfer')->where('subject_id', $record->id)->exists());

        $this->sendToRefinery($record, 'Other Refinery')->assertSessionHasErrors(['refinery' => "{$record->receipt_no} was already sent to MMTC-PAMP."]);
        $this->assertSame('MMTC-PAMP', $record->fresh()->refinery_name);
    }

    public function test_pending_receipt_cannot_go_to_the_refinery(): void
    {
        $record = $this->exchangeReceipt(['status' => 'pending_approval']);

        $this->sendToRefinery($record)->assertSessionHasErrors('refinery');

        $this->assertSame('pending_approval', $record->fresh()->status);
    }

    public function test_receipt_adjusted_on_an_invoice_cannot_be_deleted_but_can_go_to_the_refinery(): void
    {
        $record = $this->exchangeReceipt();
        $this->checkout([$this->customItem()], ['customer_id' => $record->customer_id, 'old_gold_purchase_id' => $record->id])->assertSessionHasNoErrors();
        $this->assertNotNull($record->fresh()->invoice_id);

        $this->delete(route('old_gold.destroy', $record))->assertSessionHasErrors('delete');
        $this->assertModelExists($record);

        $this->sendToRefinery($record)->assertSessionHasNoErrors();
        $this->assertSame('refinery_transferred', $record->fresh()->status);
    }

    public function test_receipt_sent_to_the_refinery_cannot_be_deleted(): void
    {
        $record = $this->exchangeReceipt(['status' => 'refinery_transferred', 'refinery_name' => 'MMTC-PAMP', 'refinery_transfer_date' => now()]);

        $this->delete(route('old_gold.destroy', $record))->assertSessionHasErrors('delete');

        $this->assertModelExists($record);
    }

    public function test_deleting_a_pending_receipt_withdraws_its_request(): void
    {
        $this->enforceRoles();
        $this->actingAs($this->user('cashier@jewelerp.in'))->storeReceipt()->assertSessionHasNoErrors();
        $record = OldGoldPurchase::latest('id')->firstOrFail();

        $this->actingAs($this->user())->delete(route('old_gold.destroy', $record))->assertSessionHasNoErrors();

        $this->assertModelMissing($record);
        $this->assertDatabaseHas('approval_requests', ['subject_type' => Relation::getMorphAlias(OldGoldPurchase::class), 'subject_id' => $record->id, 'status' => 'rejected']);
    }

    public function test_approved_unused_receipt_cannot_be_deleted(): void
    {
        $record = $this->exchangeReceipt(['settlement_type' => 'cash']);

        $this->delete(route('old_gold.destroy', $record))
            ->assertSessionHasErrors(['delete' => "Can't delete {$record->receipt_no}: it is approved, so it is the custody record of gold the shop holds."]);

        $this->assertModelExists($record);
    }

    public function test_rejected_receipt_can_be_deleted(): void
    {
        $record = $this->exchangeReceipt(['status' => 'rejected']);

        $this->delete(route('old_gold.destroy', $record))->assertSessionHasNoErrors();

        $this->assertModelMissing($record);
    }

    public function test_page_hides_refinery_and_delete_for_custody_records_and_for_cashiers(): void
    {
        $sent = $this->exchangeReceipt(['status' => 'refinery_transferred', 'refinery_name' => 'MMTC-PAMP', 'refinery_transfer_date' => now()]);
        $approved = $this->exchangeReceipt();
        $open = $this->exchangeReceipt(['status' => 'pending_approval']);
        $action = fn (string $url): string => 'action="'.$url.'"';

        $this->get(route('old_gold.index'))
            ->assertOk()
            ->assertDontSee($action(route('old_gold.refinery', $sent)), false)
            ->assertDontSee($action(route('old_gold.destroy', $sent)), false)
            ->assertSee($action(route('old_gold.refinery', $approved)), false)
            ->assertDontSee($action(route('old_gold.destroy', $approved)), false)
            ->assertDontSee($action(route('old_gold.refinery', $open)), false)
            ->assertSee($action(route('old_gold.destroy', $open)), false);

        $this->enforceRoles();
        $this->actingAs($this->user('cashier@jewelerp.in'))
            ->get(route('old_gold.index'))
            ->assertOk()
            ->assertDontSee($action(route('old_gold.refinery', $approved)), false)
            ->assertDontSee($action(route('old_gold.destroy', $open)), false);
    }

    public function test_cancelling_the_invoice_frees_the_receipt_again(): void
    {
        $record = $this->exchangeReceipt();
        $this->checkout([$this->customItem()], ['customer_id' => $record->customer_id, 'old_gold_purchase_id' => $record->id])->assertSessionHasNoErrors();

        $this->post(route('pos.cancel', Invoice::latest('id')->firstOrFail()))->assertSessionHasNoErrors();

        $this->assertNull($record->fresh()->invoice_id);
        $this->sendToRefinery($record)->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeReceipt(array $overrides = []): TestResponse
    {
        $payload = array_filter($overrides + [
            'branch_id' => $this->headOffice()->id,
            'customer_id' => $this->customer()->id,
            'item_description' => 'Old 22K bangle',
            'gross_weight' => 10,
            'stone_weight' => 0.5,
            'tested_purity' => '22K',
            'purity_pct' => 91.6,
            'applied_rate' => null,
            'deduction_pct' => 2,
            'melting_loss_pct' => 1,
            'settlement_type' => 'exchange',
            'customer_declaration' => '1',
        ], fn ($value): bool => $value !== null);

        return $this->from(route('old_gold.index'))->post(route('old_gold.store'), $payload);
    }

    private function sendToRefinery(OldGoldPurchase $record, string $refinery = 'MMTC-PAMP'): TestResponse
    {
        return $this->from(route('old_gold.index'))->post(route('old_gold.refinery', $record), ['refinery_name' => $refinery]);
    }
}

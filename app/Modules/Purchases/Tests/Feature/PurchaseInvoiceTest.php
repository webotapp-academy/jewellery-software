<?php

namespace App\Modules\Purchases\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Models\SupplierPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_records_a_bill_and_its_initial_payment_together(): void
    {
        $this->post(route('purchases.store'), $this->bill([
            'total_amount' => '5000',
            'paid_amount' => '1000',
            'payment_method' => 'upi',
            'payment_reference' => 'UTR-778899',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $bill = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertSame('partial', $bill->status);
        $this->assertEquals(1000, $bill->paid_amount);

        $payment = SupplierPayment::where('purchase_invoice_id', $bill->id)->sole();
        $this->assertEquals(1000, $payment->amount);
        $this->assertSame('upi', $payment->method);
        $this->assertSame('UTR-778899', $payment->reference_no);
        $this->assertSame($bill->supplier_id, $payment->supplier_id);

        $this->assertSame(1, ActivityLog::where('module', 'Purchases')->where('action', 'create')->where('subject_id', $bill->id)->count());
    }

    public function test_an_unpaid_bill_creates_no_payment_and_blank_amounts_store_as_zero(): void
    {
        $this->post(route('purchases.store'), $this->bill([
            'paid_amount' => '',
            'stone_amount' => '',
            'making_amount' => '',
            'gst_amount' => '',
        ]))->assertSessionHasNoErrors();

        $bill = PurchaseInvoice::latest('id')->firstOrFail();
        $this->assertSame('unpaid', $bill->status);
        $this->assertEquals(0, $bill->paid_amount);
        $this->assertEquals(0, $bill->stone_amount);
        $this->assertSame(0, $bill->payments()->count());
    }

    public function test_paying_the_whole_bill_up_front_marks_it_paid(): void
    {
        $this->post(route('purchases.store'), $this->bill(['total_amount' => '2500.50', 'paid_amount' => '2500.50', 'payment_method' => 'cash']))
            ->assertSessionHasNoErrors();

        $this->assertSame('paid', PurchaseInvoice::latest('id')->firstOrFail()->status);
    }

    public function test_paid_now_above_the_bill_total_is_rejected(): void
    {
        $before = [PurchaseInvoice::count(), SupplierPayment::count()];

        $this->post(route('purchases.store'), $this->bill(['total_amount' => '1000', 'paid_amount' => '1000.01', 'payment_method' => 'cash']))
            ->assertSessionHasErrors('paid_amount');

        $this->assertSame($before, [PurchaseInvoice::count(), SupplierPayment::count()]);
    }

    public function test_bill_parts_above_the_total_are_rejected(): void
    {
        $this->post(route('purchases.store'), $this->bill(['total_amount' => '1000', 'making_amount' => '600', 'gst_amount' => '500']))
            ->assertSessionHasErrors('total_amount');
    }

    public function test_a_payment_method_is_required_when_something_is_paid_and_must_be_known(): void
    {
        $this->post(route('purchases.store'), $this->bill(['paid_amount' => '100']))
            ->assertSessionHasErrors('payment_method');

        $this->post(route('purchases.store'), $this->bill(['paid_amount' => '100', 'payment_method' => 'barter']))
            ->assertSessionHasErrors('payment_method');
    }

    public function test_rejects_unknown_metals_inactive_branches_and_inactive_suppliers(): void
    {
        $inactiveBranch = Branch::query()->firstOrFail()->replicate(['code'])->fill(['code' => 'OFF-1', 'is_active' => false]);
        $inactiveBranch->save();
        $inactiveSupplier = Supplier::create(['code' => 'SUP-OFF', 'name' => 'Dormant', 'category' => 'gold_supplier', 'is_active' => false]);

        $this->post(route('purchases.store'), $this->bill([
            'metal_type' => 'Copper',
            'branch_id' => $inactiveBranch->id,
            'supplier_id' => $inactiveSupplier->id,
        ]))->assertSessionHasErrors(['metal_type', 'branch_id', 'supplier_id']);
    }

    public function test_a_bill_with_nothing_paid_can_be_deleted(): void
    {
        $this->post(route('purchases.store'), $this->bill())->assertSessionHasNoErrors();
        $bill = PurchaseInvoice::latest('id')->firstOrFail();

        $this->delete(route('purchases.destroy', $bill))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertModelMissing($bill);
        $this->assertSame(1, ActivityLog::where('module', 'Purchases')->where('action', 'delete')->count());
    }

    public function test_a_bill_with_supplier_payments_cannot_be_deleted(): void
    {
        $this->post(route('purchases.store'), $this->bill(['paid_amount' => '500', 'payment_method' => 'cash']))->assertSessionHasNoErrors();
        $bill = PurchaseInvoice::latest('id')->firstOrFail();

        $this->delete(route('purchases.destroy', $bill))->assertSessionHasErrors('delete');

        $this->assertStringContainsString('1 supplier payment(s)', session('errors')->first('delete'));
        $this->assertModelExists($bill);
        $this->assertSame(1, $bill->payments()->count());
    }

    public function test_a_bill_marked_paid_without_payment_rows_cannot_be_deleted(): void
    {
        $bill = PurchaseInvoice::where('paid_amount', '>', 0)->doesntHave('payments')->firstOrFail();

        $this->delete(route('purchases.destroy', $bill))->assertSessionHasErrors('delete');

        $this->assertStringContainsString('has already been paid against it', session('errors')->first('delete'));
        $this->assertModelExists($bill);
    }

    /**
     * @param  array<string, string|int>  $overrides
     * @return array<string, string|int>
     */
    private function bill(array $overrides = []): array
    {
        return $overrides + [
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'branch_id' => Branch::where('is_active', true)->firstOrFail()->id,
            'bill_date' => now()->toDateString(),
            'metal_type' => 'Gold',
            'purity' => '22K',
            'metal_weight' => '10.5',
            'total_amount' => '75000',
            'paid_amount' => '0',
        ];
    }
}

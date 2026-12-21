<?php

namespace App\Modules\Purchases\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Purchases\Actions\RecordSupplierPayment;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Purchases\Models\Supplier;
use App\Modules\Purchases\Models\SupplierPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupplierPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_a_part_payment_is_recorded_and_moves_the_bill_forward(): void
    {
        $bill = $this->bill(10000, 2000);

        $this->post(route('suppliers.pay'), $this->payment($bill, '3000', ['method' => 'cheque', 'reference_no' => 'CHQ-0042']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $bill->refresh();
        $this->assertEquals(5000, $bill->paid_amount);
        $this->assertSame('partial', $bill->status);

        $payment = SupplierPayment::where('purchase_invoice_id', $bill->id)->sole();
        $this->assertEquals(3000, $payment->amount);
        $this->assertSame('cheque', $payment->method);
        $this->assertSame('CHQ-0042', $payment->reference_no);
        $this->assertSame(1, ActivityLog::where('module', 'Purchases')->where('action', 'pay')->where('subject_id', $payment->id)->count());
    }

    public function test_paying_the_exact_due_marks_the_bill_paid(): void
    {
        $bill = $this->bill(10000, 9999.5);

        $this->post(route('suppliers.pay'), $this->payment($bill, '0.50'))->assertSessionHasNoErrors();

        $this->assertSame('paid', $bill->refresh()->status);
        $this->assertEquals(10000, $bill->paid_amount);
    }

    public function test_a_payment_above_the_amount_due_is_refused(): void
    {
        $bill = $this->bill(10000, 4000);

        $this->post(route('suppliers.pay'), $this->payment($bill, '6000.01'))->assertSessionHasErrors('amount');

        $this->assertStringContainsString('more than the ₹6,000.00 still due', session('errors')->first('amount'));
        $this->assertEquals(4000, $bill->refresh()->paid_amount);
        $this->assertSame(0, SupplierPayment::where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_a_second_identical_payment_is_refused_after_the_first_settles_the_bill(): void
    {
        $bill = $this->bill(10000, 4000);

        $this->post(route('suppliers.pay'), $this->payment($bill, '6000'))->assertSessionHasNoErrors();
        $this->post(route('suppliers.pay'), $this->payment($bill, '6000'))->assertSessionHasErrors('amount');

        $this->assertStringContainsString('already fully paid', session('errors')->first('amount'));
        $this->assertEquals(10000, $bill->refresh()->paid_amount);
        $this->assertSame(1, SupplierPayment::where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_the_due_is_rechecked_against_the_locked_row_not_a_stale_copy(): void
    {
        $bill = $this->bill(10000, 0);
        $staleId = $bill->id;
        $action = app(RecordSupplierPayment::class);
        $data = ['purchase_invoice_id' => $staleId, 'amount' => '7000', 'method' => 'cash', 'payment_date' => now()->toDateString()];

        $action->handle($data);

        try {
            $action->handle($data);
            $this->fail('The second payment should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertEquals(7000, $bill->refresh()->paid_amount);
        $this->assertSame(1, SupplierPayment::where('purchase_invoice_id', $staleId)->count());
    }

    #[DataProvider('closedStatuses')]
    public function test_a_returned_or_cancelled_bill_cannot_be_paid(string $status): void
    {
        $bill = $this->bill(10000, 0, $status);

        $this->post(route('suppliers.pay'), $this->payment($bill, '100'))->assertSessionHasErrors('purchase_invoice_id');

        $this->assertSame(0, SupplierPayment::where('purchase_invoice_id', $bill->id)->count());
        $this->assertEquals(0, $bill->refresh()->paid_amount);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function closedStatuses(): array
    {
        return ['returned' => ['returned'], 'cancelled' => ['cancelled']];
    }

    public function test_rejects_unknown_methods_zero_amounts_and_sub_paisa_amounts(): void
    {
        $bill = $this->bill(10000, 0);

        $this->post(route('suppliers.pay'), $this->payment($bill, '100', ['method' => 'gold_coins']))->assertSessionHasErrors('method');
        $this->post(route('suppliers.pay'), $this->payment($bill, '0'))->assertSessionHasErrors('amount');
        $this->post(route('suppliers.pay'), $this->payment($bill, '10.005'))->assertSessionHasErrors('amount');

        $this->assertSame(0, SupplierPayment::where('purchase_invoice_id', $bill->id)->count());
    }

    private function bill(float $total, float $paid, ?string $status = null): PurchaseInvoice
    {
        return PurchaseInvoice::create([
            'bill_no' => 'PUR-T'.random_int(10000, 99999),
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'branch_id' => Branch::query()->firstOrFail()->id,
            'bill_date' => now()->subDay(),
            'metal_type' => 'Gold',
            'purity' => '22K',
            'metal_weight' => 10,
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => $status ?? PurchaseInvoice::statusFor($paid, $total),
        ]);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string|int>
     */
    private function payment(PurchaseInvoice $bill, string $amount, array $overrides = []): array
    {
        return $overrides + [
            'purchase_invoice_id' => $bill->id,
            'amount' => $amount,
            'method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
        ];
    }
}

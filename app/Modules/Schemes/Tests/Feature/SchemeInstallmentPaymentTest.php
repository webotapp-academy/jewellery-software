<?php

namespace App\Modules\Schemes\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\User;
use App\Modules\Schemes\Models\GoldScheme;
use App\Modules\Schemes\Models\SchemeInstallment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemeInstallmentPaymentTest extends TestCase
{
    use RefreshDatabase;

    private GoldScheme $scheme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->scheme = GoldScheme::where('scheme_no', 'SCH-2026-001')->firstOrFail(); // #1-2 paid, total 20,000
    }

    public function test_collecting_the_next_installment_records_it_once(): void
    {
        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'cash'])
            ->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'collected by Cash'));

        $installment = $this->installment(3);
        $this->assertSame('paid', $installment->status);
        $this->assertSame('cash', $installment->method);
        $this->assertNotNull($installment->receipt_no);
        $this->assertEquals(30000, $this->scheme->fresh()->total_paid);
        $this->assertSame(1, ActivityLog::where('action', 'collect_installment')->where('subject_id', $installment->id)->count());
    }

    public function test_second_collection_of_the_same_installment_is_refused(): void
    {
        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'upi'])->assertSessionHasNoErrors();

        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'upi'])
            ->assertSessionHasErrors(['installment' => 'Installment #3 of SCH-2026-001 is already paid.']);

        $this->assertEquals(30000, $this->scheme->fresh()->total_paid);
    }

    public function test_installments_are_collected_in_order(): void
    {
        $this->post(route('schemes.pay', $this->installment(5)), ['method' => 'upi'])
            ->assertSessionHasErrors(['installment' => 'Collect installment #3 of SCH-2026-001 first; installments are paid in order.']);

        $this->assertSame('pending', $this->installment(5)->status);
        $this->assertEquals(20000, $this->scheme->fresh()->total_paid);
    }

    public function test_inactive_scheme_takes_no_payments(): void
    {
        $this->scheme->update(['status' => 'cancelled']);

        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'upi'])
            ->assertSessionHasErrors(['installment' => "Scheme SCH-2026-001 is cancelled; it can't take payments."]);

        $this->assertSame('pending', $this->installment(3)->status);
    }

    public function test_payment_method_is_required_and_whitelisted(): void
    {
        $this->post(route('schemes.pay', $this->installment(3)))->assertSessionHasErrors('method');
        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'crypto'])->assertSessionHasErrors('method');
        $this->assertSame('pending', $this->installment(3)->status);

        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('cash', $this->installment(3)->method);
    }

    public function test_collecting_the_last_installment_matures_the_scheme(): void
    {
        foreach (range(3, 11) as $number) {
            $this->post(route('schemes.pay', $this->installment($number)), ['method' => 'upi'])->assertSessionHasNoErrors();
        }

        $scheme = $this->scheme->fresh();
        $this->assertSame('matured', $scheme->status);
        $this->assertEquals(110000, $scheme->total_paid);
    }

    public function test_only_the_next_installment_offers_collect_and_paid_ones_show_their_method(): void
    {
        $this->post(route('schemes.pay', $this->installment(3)), ['method' => 'cheque'])->assertSessionHasNoErrors();

        $this->get(route('schemes.index'))
            ->assertOk()
            ->assertSee(route('schemes.pay', $this->installment(4)))
            ->assertDontSee(route('schemes.pay', $this->installment(5)))
            ->assertSee('Payment method for installment #4')
            ->assertSee('✓ Paid · Cheque', false);
    }

    private function installment(int $number): SchemeInstallment
    {
        return SchemeInstallment::where('gold_scheme_id', $this->scheme->id)->where('installment_no', $number)->firstOrFail();
    }
}

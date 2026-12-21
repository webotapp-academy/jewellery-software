<?php

namespace App\Modules\Schemes\Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Schemes\Models\GoldScheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoldSchemeEnrolmentTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->customer = Customer::where('customer_code', 'CUST-001')->firstOrFail();
    }

    public function test_enrolment_creates_the_scheme_and_its_full_schedule(): void
    {
        $this->post(route('schemes.store'), $this->payload(['start_date' => '2027-01-31']))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $scheme = GoldScheme::where('customer_id', $this->customer->id)->firstOrFail();
        $this->assertSame('active', $scheme->status);
        $this->assertEquals(0, $scheme->total_paid);
        $this->assertSame('2027-12-31', $scheme->maturity_date->toDateString());
        $this->assertSame(11, $scheme->installments()->where('status', 'pending')->count());
        $this->assertSame('2027-02-28', $scheme->installments()->where('installment_no', 2)->firstOrFail()->due_date->toDateString());
        $this->assertDatabaseHas('activity_logs', ['module' => 'GoldScheme', 'action' => 'create', 'subject_id' => $scheme->id]);
    }

    public function test_cleared_bonus_field_means_no_bonus(): void
    {
        $this->post(route('schemes.store'), $this->payload(['bonus_amount' => '']))->assertSessionHasNoErrors();

        $this->assertEquals(0, GoldScheme::where('customer_id', $this->customer->id)->value('bonus_amount'));
    }

    public function test_second_active_enrolment_in_the_same_scheme_is_refused(): void
    {
        $this->post(route('schemes.store'), $this->payload())->assertSessionHasNoErrors();

        $this->post(route('schemes.store'), $this->payload())
            ->assertSessionHasErrors('customer_id');

        $this->assertSame(1, GoldScheme::where('customer_id', $this->customer->id)->count());
    }

    public function test_a_different_scheme_or_a_finished_one_does_not_block_enrolment(): void
    {
        $this->post(route('schemes.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('schemes.store'), $this->payload(['scheme_name' => 'Diamond Saver']))->assertSessionHasNoErrors();

        GoldScheme::where('scheme_name', 'Jewel Dhan 11+1 Plan')->where('customer_id', $this->customer->id)->update(['status' => 'matured']);
        $this->post(route('schemes.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(3, GoldScheme::where('customer_id', $this->customer->id)->count());
    }

    public function test_invalid_enrolments_are_rejected_without_writing_anything(): void
    {
        $inactive = Branch::create(['name' => 'Closed', 'code' => 'CLS', 'is_active' => false]);

        $this->post(route('schemes.store'), $this->payload([
            'branch_id' => $inactive->id,
            'customer_id' => 999,
            'monthly_amount' => 100,
            'duration_months' => 48,
            'bonus_amount' => -1,
            'start_date' => 'soon',
        ]))->assertSessionHasErrors(['branch_id', 'customer_id', 'monthly_amount', 'duration_months', 'bonus_amount', 'start_date']);

        $this->assertSame(1, GoldScheme::count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => Branch::where('is_active', true)->firstOrFail()->id,
            'customer_id' => $this->customer->id,
            'scheme_name' => 'Jewel Dhan 11+1 Plan',
            'monthly_amount' => 5000,
            'duration_months' => 11,
            'bonus_amount' => 5000,
            'start_date' => '2027-01-15',
        ];
    }
}

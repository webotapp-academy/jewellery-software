<?php

namespace App\Modules\Crm\Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\LoyaltyTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->customer = Customer::where('customer_code', 'CUST-002')->firstOrFail(); // 420 points
    }

    public function test_earning_adds_points_with_ledger_line_and_audit(): void
    {
        $this->post(route('crm.loyalty', $this->customer), ['type' => 'earn', 'points' => 80, 'description' => 'Festival bonus'])
            ->assertSessionHasNoErrors();

        $this->assertSame(500, $this->customer->fresh()->loyalty_points);
        $this->assertDatabaseHas('loyalty_transactions', ['customer_id' => $this->customer->id, 'type' => 'earn', 'points' => 80]);
        $this->assertDatabaseHas('activity_logs', ['module' => 'CRM', 'action' => 'loyalty_earn']);
    }

    public function test_redeeming_the_whole_balance_is_allowed(): void
    {
        $this->post(route('crm.loyalty', $this->customer), ['type' => 'redeem', 'points' => 420, 'description' => 'Gift voucher'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $this->customer->fresh()->loyalty_points);
    }

    public function test_redeeming_more_than_the_balance_is_refused(): void
    {
        $this->post(route('crm.loyalty', $this->customer), ['type' => 'redeem', 'points' => 421, 'description' => 'Too much'])
            ->assertSessionHasErrors(['points' => 'Insufficient loyalty points: Rohan Mehta has 420.']);

        $this->assertSame(420, $this->customer->fresh()->loyalty_points);
        $this->assertSame(0, LoyaltyTransaction::where('customer_id', $this->customer->id)->count());
    }

    public function test_repeated_redemption_is_rechecked_against_the_new_balance(): void
    {
        $request = ['type' => 'redeem', 'points' => 300, 'description' => 'Voucher'];

        $this->post(route('crm.loyalty', $this->customer), $request)->assertSessionHasNoErrors();
        $this->post(route('crm.loyalty', $this->customer), $request)->assertSessionHasErrors('points');

        $this->assertSame(120, $this->customer->fresh()->loyalty_points);
        $this->assertSame(1, LoyaltyTransaction::where('customer_id', $this->customer->id)->count());
    }

    public function test_adjust_can_correct_downwards_but_not_below_zero(): void
    {
        $this->post(route('crm.loyalty', $this->customer), ['type' => 'adjust', 'points' => -20, 'description' => 'Duplicate earn'])
            ->assertSessionHasNoErrors();

        $this->assertSame(400, $this->customer->fresh()->loyalty_points);
        $this->assertDatabaseHas('loyalty_transactions', ['type' => 'adjust', 'points' => -20]);

        $this->post(route('crm.loyalty', $this->customer), ['type' => 'adjust', 'points' => -401, 'description' => 'Wrong'])
            ->assertSessionHasErrors('points');

        $this->assertSame(400, $this->customer->fresh()->loyalty_points);
    }

    public function test_adjust_upwards_adds_points(): void
    {
        $this->post(route('crm.loyalty', $this->customer), ['type' => 'adjust', 'points' => 30, 'description' => 'Missed earn'])
            ->assertSessionHasNoErrors();

        $this->assertSame(450, $this->customer->fresh()->loyalty_points);
    }

    public function test_invalid_requests_change_nothing(): void
    {
        $invalid = [
            ['type' => 'earn', 'points' => -5, 'description' => 'Negative earn'],
            ['type' => 'redeem', 'points' => 0, 'description' => 'Zero redeem'],
            ['type' => 'adjust', 'points' => 0, 'description' => 'Zero correction'],
            ['type' => 'gift', 'points' => 5, 'description' => 'Unknown type'],
            ['type' => 'earn', 'points' => 5],
        ];

        foreach ($invalid as $payload) {
            $this->post(route('crm.loyalty', $this->customer), $payload)->assertSessionHasErrors();
        }

        $this->assertSame(420, $this->customer->fresh()->loyalty_points);
        $this->assertSame(0, LoyaltyTransaction::where('customer_id', $this->customer->id)->count());
    }

    public function test_profile_ledger_shows_corrections_with_their_sign(): void
    {
        LoyaltyTransaction::create(['customer_id' => $this->customer->id, 'points' => -25, 'type' => 'adjust', 'description' => 'Typo fix']);
        LoyaltyTransaction::create(['customer_id' => $this->customer->id, 'points' => 40, 'type' => 'redeem', 'description' => 'Voucher']);

        $this->get(route('crm.show', $this->customer))
            ->assertOk()
            ->assertSeeInOrder(['Typo fix (Adjust)', '-25'])
            ->assertSeeInOrder(['Voucher (Redeem)', '-40']);
    }
}

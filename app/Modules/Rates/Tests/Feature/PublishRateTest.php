<?php

namespace App\Modules\Rates\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublishRateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_approver_publishes_24k_with_derived_purities_in_effect_at_once(): void
    {
        $current = MetalRate::latestRate('Gold', '24K');
        $before = MetalRate::count();
        $requestsBefore = ApprovalRequest::count();

        $this->from(route('rates.index'))
            ->post(route('rates.store'), $this->rate(['rate_per_gram' => $current + 100, 'auto_calculate_purities' => '1']))
            ->assertRedirect(route('rates.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Metal rate published.');

        $this->assertSame($before + 6, MetalRate::count());
        $this->assertSame(['approved'], MetalRate::latest('id')->take(6)->pluck('status')->unique()->values()->all());
        $this->assertEqualsWithDelta($current + 100, MetalRate::latestRate('Gold', '24K'), 0.001);
        $this->assertEqualsWithDelta(round(($current + 100) * 0.9167, 2), MetalRate::latestRate('Gold', '22K'), 0.001);
        $this->assertSame($requestsBefore, ApprovalRequest::count());
        $this->assertTrue(ActivityLog::where('module', 'MetalRates')->where('action', 'create')->exists());
    }

    public function test_user_without_approval_rights_creates_pending_rates_with_one_linked_request(): void
    {
        $clerk = $this->rateClerk();
        $current = MetalRate::latestRate('Gold', '24K');

        $this->actingAs($clerk)
            ->post(route('rates.store'), $this->rate(['rate_per_gram' => $current + 50, 'auto_calculate_purities' => '1']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rate change submitted for approval.');

        $pending = MetalRate::where('status', 'pending')->orderBy('id')->get();
        $this->assertCount(6, $pending);
        $this->assertEqualsWithDelta($current, MetalRate::latestRate('Gold', '24K'), 0.001, 'Pending rates must not take effect.');

        $request = ApprovalRequest::whereMorphedTo('subject', MetalRate::class)->sole();
        $this->assertSame('metal_rate', $request->subject_type);
        $this->assertSame($pending->first()->id, $request->subject_id);
        $this->assertSame('pending', $request->status);
        $this->assertSame($pending->skip(1)->pluck('id')->all(), $request->payload['linked_rate_ids']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidRates(): array
    {
        return [
            'unknown metal' => [['metal_type' => 'Copper'], 'metal_type'],
            'purity of another metal' => [['metal_type' => 'Silver', 'purity' => '22K'], 'purity'],
            'made-up purity' => [['purity' => '23K'], 'purity'],
            'zero rate' => [['rate_per_gram' => 0], 'rate_per_gram'],
            'negative rate' => [['rate_per_gram' => -5], 'rate_per_gram'],
            'text rate' => [['rate_per_gram' => 'abc'], 'rate_per_gram'],
            'backdated' => [['effective_at' => '2020-01-01 10:00'], 'effective_at'],
            'unknown branch' => [['branch_id' => 999999], 'branch_id'],
            'overlong notes' => [['notes' => str_repeat('x', 256)], 'notes'],
            'non-boolean auto-calculate' => [['auto_calculate_purities' => 'maybe'], 'auto_calculate_purities'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidRates')]
    public function test_invalid_input_is_refused_without_writing(array $override, string $field): void
    {
        $before = MetalRate::count();

        $this->from(route('rates.index'))
            ->post(route('rates.store'), $this->rate($override))
            ->assertRedirect(route('rates.index'))
            ->assertSessionHasErrors($field);

        $this->assertSame($before, MetalRate::count());
    }

    public function test_inactive_branch_is_refused(): void
    {
        $branch = Branch::firstOrFail();
        $branch->update(['is_active' => false]);

        $this->post(route('rates.store'), $this->rate(['branch_id' => $branch->id]))->assertSessionHasErrors('branch_id');
    }

    public function test_a_rate_more_than_three_times_the_current_one_is_refused_as_a_typo(): void
    {
        $current = MetalRate::latestRate('Gold', '24K');

        $this->post(route('rates.store'), $this->rate(['rate_per_gram' => $current * 10]))
            ->assertSessionHasErrors(['rate_per_gram' => 'This is more than 3x the Gold 24K rate in effect ('.CurrencyFormatter::inr($current, 2).'/g). Check the figure for a typo.']);

        $this->post(route('rates.store'), $this->rate(['rate_per_gram' => $current / 10]))
            ->assertSessionHasErrors('rate_per_gram');

        $this->assertEqualsWithDelta($current, MetalRate::latestRate('Gold', '24K'), 0.001);
    }

    public function test_any_positive_rate_is_accepted_when_none_is_in_effect_yet(): void
    {
        $this->post(route('rates.store'), $this->rate(['metal_type' => 'Silver', 'purity' => '925', 'rate_per_gram' => 88.5]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(88.5, MetalRate::latestRate('Silver', '925'), 0.001);
    }

    public function test_today_and_future_effective_dates_are_accepted(): void
    {
        $this->post(route('rates.store'), $this->rate(['effective_at' => now()->startOfDay()->addMinute()->format('Y-m-d\TH:i')]))
            ->assertSessionHasNoErrors();
        $this->post(route('rates.store'), $this->rate(['effective_at' => now()->addDays(2)->format('Y-m-d\TH:i')]))
            ->assertSessionHasNoErrors();
    }

    public function test_role_without_rates_module_is_forbidden_when_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $before = MetalRate::count();

        $this->actingAs(User::where('email', 'cashier@jewelerp.in')->firstOrFail())
            ->post(route('rates.store'), $this->rate())
            ->assertForbidden();

        $this->assertSame($before, MetalRate::count());
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function rate(array $override = []): array
    {
        return $override + [
            'branch_id' => '',
            'metal_type' => 'Gold',
            'purity' => '24K',
            'rate_per_gram' => MetalRate::latestRate('Gold', '24K') + 10,
            'effective_at' => now()->format('Y-m-d\TH:i'),
            'notes' => 'Morning IBJA opening rate',
        ];
    }

    /** A role that may use the rates module but not approve (no "approvals" key), with enforcement on. */
    private function rateClerk(): User
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        RolePermission::create(['role' => 'rate_clerk', 'permissions' => ['rates']]);

        return User::factory()->create(['role' => 'rate_clerk', 'branch_id' => $this->admin->branch_id, 'is_active' => true]);
    }
}

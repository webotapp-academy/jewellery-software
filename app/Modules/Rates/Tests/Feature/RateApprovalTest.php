<?php

namespace App\Modules\Rates\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\RolePermission;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Rates\Actions\DecideRateApproval;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RateApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->manager = User::where('email', 'manager@jewelerp.in')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_approving_from_the_rates_screen_applies_to_linked_purities_and_closes_the_request(): void
    {
        [$subject, $linked, $request] = $this->pendingRequest($this->manager);

        $this->from(route('rates.index'))
            ->post(route('rates.approve', $subject))
            ->assertRedirect(route('rates.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rate approved.');

        foreach ([$subject, ...$linked] as $rate) {
            $this->assertSame('approved', $rate->fresh()->status);
            $this->assertSame($this->admin->id, $rate->fresh()->approved_by);
        }

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($this->admin->id, $request->approved_by);
        $this->assertNotNull($request->decided_at);
        $this->assertEqualsWithDelta((float) $subject->rate_per_gram, MetalRate::latestRate('Gold', '24K'), 0.001);
        $this->assertTrue(ActivityLog::where('module', 'MetalRates')->where('action', 'approve')->exists());
    }

    public function test_a_second_approval_of_the_same_rate_is_refused(): void
    {
        [$subject] = $this->pendingRequest($this->manager);

        $this->post(route('rates.approve', $subject))->assertSessionHasNoErrors();
        $this->post(route('rates.approve', $subject))
            ->assertSessionHasErrors(['approval' => "This Gold 24K rate has already been approved; it can't be decided again."]);

        $this->assertSame(1, ActivityLog::where('module', 'MetalRates')->where('action', 'approve')->count());
    }

    public function test_nobody_approves_their_own_rate(): void
    {
        [$subject, $linked, $request] = $this->pendingRequest($this->admin);

        $this->post(route('rates.approve', $subject))
            ->assertSessionHasErrors('approval');

        $this->assertSame('pending', $subject->fresh()->status);
        $this->assertSame('pending', $linked[0]->fresh()->status);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_a_rate_without_its_own_request_is_approved_alone(): void
    {
        [$subject, $linked, $request] = $this->pendingRequest($this->manager);

        $this->post(route('rates.approve', $linked[0]))->assertSessionHasNoErrors();

        $this->assertSame('approved', $linked[0]->fresh()->status);
        $this->assertSame('pending', $linked[1]->fresh()->status);
        $this->assertSame('pending', $subject->fresh()->status);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_rejecting_through_the_approvals_contract_rejects_the_rate_and_its_linked_purities(): void
    {
        [$subject, $linked, $request] = $this->pendingRequest($this->manager);
        $linked[0]->update(['status' => 'approved', 'approved_by' => $this->admin->id]);

        app(DecideRateApproval::class)->decide($request, false, $this->admin);

        $this->assertSame('rejected', $subject->fresh()->status);
        $this->assertNull($subject->fresh()->approved_by);
        $this->assertSame('approved', $linked[0]->fresh()->status, 'A rate decided on its own keeps its decision.');
        $this->assertSame('rejected', $linked[1]->fresh()->status);
        $this->assertTrue(ActivityLog::where('module', 'MetalRates')->where('action', 'reject')->exists());
    }

    public function test_a_rate_can_be_withdrawn_by_the_person_who_entered_it(): void
    {
        [$subject, , $request] = $this->pendingRequest($this->admin);

        app(DecideRateApproval::class)->decide($request, false, $this->admin);

        $this->assertSame('rejected', $subject->fresh()->status);
    }

    public function test_the_contract_refuses_a_request_whose_rate_was_deleted(): void
    {
        [$subject, , $request] = $this->pendingRequest($this->manager);
        $subject->delete();

        $this->expectException(ValidationException::class);

        app(DecideRateApproval::class)->decide($request, true, $this->admin);
    }

    public function test_the_contract_refuses_a_rate_that_was_already_rejected(): void
    {
        [$subject, , $request] = $this->pendingRequest($this->manager);
        $subject->update(['status' => 'rejected']);

        try {
            app(DecideRateApproval::class)->decide($request, true, $this->admin);
            $this->fail('An already rejected rate must not be approved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('approval', $exception->errors());
        }

        $this->assertSame('rejected', $subject->fresh()->status);
    }

    public function test_only_roles_that_may_manage_rates_can_approve_when_enforced(): void
    {
        [$subject] = $this->pendingRequest($this->manager);
        Setting::set(Permissions::SETTING_KEY, '1');

        $this->actingAs(User::where('email', 'cashier@jewelerp.in')->firstOrFail())
            ->post(route('rates.approve', $subject))
            ->assertForbidden();

        $this->assertSame('pending', $subject->fresh()->status);
    }

    public function test_approve_and_delete_buttons_are_hidden_from_roles_that_cannot_manage_rates(): void
    {
        $this->pendingRequest($this->manager);
        Setting::set(Permissions::SETTING_KEY, '1');
        RolePermission::create(['role' => 'rate_clerk', 'permissions' => ['rates']]);
        $clerk = User::factory()->create(['role' => 'rate_clerk', 'branch_id' => $this->admin->branch_id, 'is_active' => true]);

        $this->actingAs($clerk)->get(route('rates.index'))->assertOk()->assertDontSee('>Approve</button>', false)->assertDontSee('>Delete</button>', false);
        $this->actingAs($this->admin)->get(route('rates.index'))->assertOk()->assertSee('>Approve</button>', false)->assertSee('>Delete</button>', false);
    }

    /**
     * A pending 24K rate entered by $requester with two auto-calculated purities linked in its request.
     *
     * @return array{MetalRate, list<MetalRate>, ApprovalRequest}
     */
    private function pendingRequest(User $requester): array
    {
        $rate24 = MetalRate::latestRate('Gold', '24K') + 40;
        $make = fn (string $purity, float $rate): MetalRate => MetalRate::create([
            'metal_type' => 'Gold',
            'purity' => $purity,
            'rate_per_gram' => $rate,
            'effective_at' => now()->subMinute(),
            'status' => 'pending',
            'created_by' => $requester->id,
        ]);

        $subject = $make('24K', $rate24);
        $linked = [$make('22K', round($rate24 * 0.9167, 2)), $make('18K', round($rate24 * 0.75, 2))];

        $request = ApprovalRequest::create([
            'branch_id' => $requester->branch_id,
            'type' => 'rate_change',
            'subject_type' => Relation::getMorphAlias(MetalRate::class),
            'subject_id' => $subject->id,
            'requested_by' => $requester->id,
            'reason' => 'Rate update request',
            'payload' => ['linked_rate_ids' => [$linked[0]->id, $linked[1]->id]],
        ]);

        return [$subject, $linked, $request];
    }
}

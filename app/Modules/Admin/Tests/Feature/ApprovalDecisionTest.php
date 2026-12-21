<?php

namespace App\Modules\Admin\Tests\Feature;

use App\Modules\Admin\Actions\ApplyApprovalDecision;
use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Contracts\DecidesApproval;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ApprovalDecisionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->requester = User::where('email', 'cashier@jewelerp.in')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_approving_applies_the_decision_to_the_subject_through_its_handler(): void
    {
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest();

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'approved', 'decision_notes' => 'Matches IBJA'])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Request #{$approval->id} approved.");

        $this->assertSame([[$approval->id, true, $this->admin->id]], $handler->calls);
        $approval->refresh();
        $this->assertSame('approved', $approval->status);
        $this->assertSame($this->admin->id, $approval->approved_by);
        $this->assertSame('Matches IBJA', $approval->decision_notes);
        $this->assertNotNull($approval->decided_at);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Approvals', 'action' => 'approved', 'subject_id' => $approval->id]);
    }

    public function test_rejecting_passes_the_rejection_to_the_handler(): void
    {
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest();

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'rejected'])->assertSessionHasNoErrors();

        $this->assertSame([[$approval->id, false, $this->admin->id]], $handler->calls);
        $this->assertSame('rejected', $approval->fresh()->status);
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest();

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->post(route('admin.approvals.decide', $approval), ['status' => 'rejected'])
            ->assertSessionHasErrors(['approval' => "Request #{$approval->id} has already been approved; a decision can't be changed."]);

        $this->assertCount(1, $handler->calls);
        $this->assertSame('approved', $approval->fresh()->status);
    }

    public function test_nobody_can_approve_their_own_request(): void
    {
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest(['requested_by' => $this->admin->id]);

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'approved'])
            ->assertSessionHasErrors('approval');

        $this->assertSame([], $handler->calls);
        $this->assertSame('pending', $approval->fresh()->status);
    }

    public function test_the_requester_may_withdraw_their_own_request_by_rejecting_it(): void
    {
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest(['requested_by' => $this->admin->id]);

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'rejected'])->assertSessionHasNoErrors();

        $this->assertSame([[$approval->id, false, $this->admin->id]], $handler->calls);
        $this->assertSame('rejected', $approval->fresh()->status);
    }

    public function test_a_refusal_from_the_subject_leaves_the_request_pending(): void
    {
        $this->app->instance(ApplyApprovalDecision::DECIDERS[MetalRate::class], new class implements DecidesApproval
        {
            public function decide(ApprovalRequest $request, bool $approved, User $decidedBy): void
            {
                throw ValidationException::withMessages(['approval' => 'This rate has already been approved.']);
            }
        });
        $approval = $this->rateRequest();

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'approved'])
            ->assertSessionHasErrors(['approval' => 'This rate has already been approved.']);

        $approval->refresh();
        $this->assertSame('pending', $approval->status);
        $this->assertNull($approval->approved_by);
        $this->assertDatabaseMissing('activity_logs', ['module' => 'Approvals', 'subject_id' => $approval->id]);
    }

    public function test_a_request_without_a_subject_updates_only_the_request(): void
    {
        $handler = $this->fakeRateHandler();
        $discount = ApprovalRequest::where('type', 'discount')->firstOrFail();

        $this->post(route('admin.approvals.decide', $discount), ['status' => 'approved'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Request #{$discount->id} approved.");

        $this->assertSame([], $handler->calls);
        $this->assertSame('approved', $discount->fresh()->status);
    }

    public function test_rejects_an_unknown_status_and_overlong_notes(): void
    {
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest();

        $this->post(route('admin.approvals.decide', $approval), ['status' => 'maybe'])->assertSessionHasErrors('status');
        $this->post(route('admin.approvals.decide', $approval), ['status' => 'approved', 'decision_notes' => str_repeat('a', 1001)])
            ->assertSessionHasErrors('decision_notes');

        $this->assertSame([], $handler->calls);
        $this->assertSame('pending', $approval->fresh()->status);
    }

    public function test_roles_without_the_approvals_key_cannot_decide_when_enforced(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');
        $handler = $this->fakeRateHandler();
        $approval = $this->rateRequest();

        $this->actingAs($this->requester)
            ->post(route('admin.approvals.decide', $approval), ['status' => 'approved'])
            ->assertForbidden();

        $this->assertSame([], $handler->calls);
        $this->assertSame('pending', $approval->fresh()->status);
    }

    public function test_security_page_lists_pending_requests_first_with_decision_buttons(): void
    {
        $this->rateRequest(['status' => 'rejected']);
        $pending = $this->rateRequest();

        $response = $this->get(route('admin.security'))->assertOk();

        $this->assertSame('pending', $response->viewData('approvals')->first()->status);
        $response->assertSee(route('admin.approvals.decide', $pending));
    }

    private function fakeRateHandler(): RecordingDecider
    {
        $handler = new RecordingDecider;
        $this->app->instance(ApplyApprovalDecision::DECIDERS[MetalRate::class], $handler);

        return $handler;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function rateRequest(array $overrides = []): ApprovalRequest
    {
        $rate = MetalRate::create([
            'metal_type' => 'Gold',
            'purity' => '24K',
            'rate_per_gram' => 7800,
            'effective_at' => now(),
            'status' => 'pending',
            'created_by' => $this->requester->id,
        ]);

        return ApprovalRequest::create($overrides + [
            'branch_id' => $this->requester->branch_id,
            'type' => 'rate_change',
            'subject_type' => Relation::getMorphAlias(MetalRate::class),
            'subject_id' => $rate->id,
            'requested_by' => $this->requester->id,
            'status' => 'pending',
            'reason' => 'Rate update request: Gold 24K',
        ]);
    }
}

/**
 * Records each decision instead of changing a subject.
 */
class RecordingDecider implements DecidesApproval
{
    /** @var list<array{int, bool, int}> */
    public array $calls = [];

    public function decide(ApprovalRequest $request, bool $approved, User $decidedBy): void
    {
        $this->calls[] = [$request->id, $approved, $decidedBy->id];
    }
}

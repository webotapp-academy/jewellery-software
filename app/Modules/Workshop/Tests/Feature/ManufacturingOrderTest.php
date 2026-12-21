<?php

namespace App\Modules\Workshop\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Workshop\Models\ManufacturingOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManufacturingOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_creating_a_job_issues_metal_with_blank_optionals_and_is_audited(): void
    {
        $this->from(route('workshop.index'))
            ->post(route('workshop.mfg.store'), $this->validJob(['labour_charge' => '', 'expected_weight' => '']))
            ->assertRedirect(route('workshop.index'))
            ->assertSessionHasNoErrors();

        $order = ManufacturingOrder::where('design_name', 'Temple Bangle')->firstOrFail();
        $this->assertSame('metal_issued', $order->stage);
        $this->assertSame('in_progress', $order->status);
        $this->assertSame(0.0, (float) $order->labour_charge);
        $this->assertStringStartsWith('MFG-', $order->job_no);
        $this->assertTrue(ActivityLog::whereMorphedTo('subject', ManufacturingOrder::class)->where('subject_id', $order->id)->where('action', 'create')->exists());
    }

    public function test_job_can_only_be_assigned_to_an_active_artisan(): void
    {
        $cashier = User::where('email', 'cashier@jewelerp.in')->firstOrFail();
        $artisan = User::where('email', 'rahim@jewelerp.in')->firstOrFail();

        $this->post(route('workshop.mfg.store'), $this->validJob(['artisan_id' => $cashier->id]))
            ->assertSessionHasErrors('artisan_id');

        $artisan->update(['is_active' => false]);
        $this->post(route('workshop.mfg.store'), $this->validJob(['artisan_id' => $artisan->id]))
            ->assertSessionHasErrors('artisan_id');

        $this->assertFalse(ManufacturingOrder::where('design_name', 'Temple Bangle')->exists());
    }

    public function test_create_rejects_unknown_metal_purity_inactive_branch_and_expected_weight_over_issued(): void
    {
        $closedBranch = Branch::firstOrFail();
        $closedBranch->update(['is_active' => false]);

        $this->post(route('workshop.mfg.store'), $this->validJob([
            'branch_id' => $closedBranch->id,
            'metal_type' => 'Brass',
            'purity' => '23K',
            'issued_weight' => 10,
            'expected_weight' => 12,
        ]))->assertSessionHasErrors(['branch_id', 'metal_type', 'purity', 'expected_weight']);

        $this->assertFalse(ManufacturingOrder::where('design_name', 'Temple Bangle')->exists());
    }

    public function test_create_rejects_a_purity_the_metal_is_not_sold_in(): void
    {
        $this->post(route('workshop.mfg.store'), $this->validJob(['metal_type' => 'Silver', 'purity' => '22K']))
            ->assertSessionHasErrors(['purity' => 'Silver is not sold in 22K. Choose one of: 999, 925.']);
        $this->post(route('workshop.mfg.store'), $this->validJob(['metal_type' => 'Gold', 'purity' => '925']))
            ->assertSessionHasErrors('purity');

        $this->assertFalse(ManufacturingOrder::where('design_name', 'Temple Bangle')->exists());

        $this->post(route('workshop.mfg.store'), $this->validJob(['metal_type' => 'Silver', 'purity' => '925']))->assertSessionHasNoErrors();
    }

    public function test_stage_moves_forward_skipping_steps_and_is_audited(): void
    {
        $order = $this->job();

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'polishing'])->assertSessionHasNoErrors();

        $this->assertSame('polishing', $order->fresh()->stage);
        $log = ActivityLog::whereMorphedTo('subject', ManufacturingOrder::class)->where('subject_id', $order->id)->where('action', 'stage')->firstOrFail();
        $this->assertSame(['from' => 'metal_issued', 'to' => 'polishing', 'actual_weight' => null, 'metal_loss' => null], $log->properties);
    }

    public function test_stage_cannot_move_backwards_or_to_an_unknown_stage(): void
    {
        $order = $this->job(['stage' => 'polishing']);

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'stone_setting'])->assertSessionHasErrors('stage');
        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'melted'])->assertSessionHasErrors('stage');
        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'polishing'])->assertSessionHasErrors('stage');

        $this->assertSame('polishing', $order->fresh()->stage);
    }

    public function test_completing_needs_the_finished_weight_and_records_metal_loss(): void
    {
        $order = $this->job(['stage' => 'qc', 'issued_weight' => 45]);

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'completed'])->assertSessionHasErrors('actual_weight');
        $this->assertSame('qc', $order->fresh()->stage);

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'completed', 'actual_weight' => '44.2'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('completed', $order->stage);
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->completed_date);
        $this->assertEqualsWithDelta(0.8, (float) $order->metal_loss, 0.0001);
    }

    public function test_finished_weight_above_the_issued_metal_is_refused(): void
    {
        $order = $this->job(['issued_weight' => 20]);

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'qc', 'actual_weight' => '20.001'])
            ->assertSessionHasErrors('actual_weight');

        $order->refresh();
        $this->assertSame('metal_issued', $order->stage);
        $this->assertSame(0.0, (float) $order->actual_weight);
    }

    public function test_weight_can_be_recorded_without_changing_stage(): void
    {
        $order = $this->job(['stage' => 'qc', 'issued_weight' => 20]);

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'qc', 'actual_weight' => '19.5'])->assertSessionHasNoErrors();
        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'completed'])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('completed', $order->stage);
        $this->assertEqualsWithDelta(0.5, (float) $order->metal_loss, 0.0001);
    }

    public function test_a_completed_job_is_final(): void
    {
        $order = $this->job(['stage' => 'completed', 'status' => 'completed', 'actual_weight' => 19]);

        $this->post(route('workshop.mfg.stage', $order), ['stage' => 'completed', 'actual_weight' => '18'])
            ->assertSessionHasErrors('stage');

        $this->assertSame(19.0, (float) $order->fresh()->actual_weight);
    }

    public function test_a_job_still_at_metal_issue_can_be_deleted(): void
    {
        $order = $this->job();

        $this->delete(route('workshop.mfg.destroy', $order))->assertSessionHasNoErrors();

        $this->assertModelMissing($order);
        $this->assertTrue(ActivityLog::where('module', 'Manufacturing')->where('action', 'delete')->exists());
    }

    public function test_a_job_past_metal_issue_cannot_be_deleted(): void
    {
        $order = $this->job(['stage' => 'stone_setting']);

        $this->from(route('workshop.index'))
            ->delete(route('workshop.mfg.destroy', $order))
            ->assertRedirect(route('workshop.index'))
            ->assertSessionHasErrors(['delete' => "Can't delete manufacturing job {$order->job_no}: it has moved past metal issue (now stone setting) and holds the issued-metal record."]);

        $this->assertModelExists($order);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validJob(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => Branch::firstOrFail()->id,
            'artisan_id' => User::where('email', 'rahim@jewelerp.in')->firstOrFail()->id,
            'design_name' => 'Temple Bangle',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'issued_weight' => '25.5',
            'expected_weight' => '24',
            'labour_charge' => '4000',
            'expected_date' => now()->addWeek()->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function job(array $overrides = []): ManufacturingOrder
    {
        return ManufacturingOrder::create($overrides + [
            'job_no' => 'MFG-T'.fake()->unique()->numberBetween(1000, 9999),
            'branch_id' => Branch::firstOrFail()->id,
            'design_name' => 'Kada',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'issued_weight' => 25,
            'stage' => 'metal_issued',
            'status' => 'in_progress',
        ]);
    }
}

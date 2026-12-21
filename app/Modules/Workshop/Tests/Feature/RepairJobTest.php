<?php

namespace App\Modules\Workshop\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepairJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_registering_a_repair_starts_unpaid_and_is_audited(): void
    {
        $this->from(route('workshop.index'))
            ->post(route('workshop.repair.store'), $this->validRepair())
            ->assertRedirect(route('workshop.index'))
            ->assertSessionHasNoErrors();

        $job = RepairJob::where('item_description', 'Anklet hook replacement')->firstOrFail();
        $this->assertSame('received', $job->status);
        $this->assertSame(0.0, (float) $job->paid_amount);
        $this->assertStringStartsWith('REP-', $job->job_no);
        $this->assertTrue(ActivityLog::whereMorphedTo('subject', RepairJob::class)->where('subject_id', $job->id)->where('action', 'create')->exists());
    }

    public function test_registering_validates_artisan_and_charges(): void
    {
        $cashier = User::where('email', 'cashier@jewelerp.in')->firstOrFail();

        $this->post(route('workshop.repair.store'), $this->validRepair(['artisan_id' => $cashier->id, 'repair_charges' => '-1', 'receiving_weight' => '0']))
            ->assertSessionHasErrors(['artisan_id', 'repair_charges', 'receiving_weight']);

        $this->assertFalse(RepairJob::where('item_description', 'Anklet hook replacement')->exists());
    }

    public function test_amounts_received_add_up_and_are_audited(): void
    {
        $job = $this->job(['repair_charges' => 850]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'received', 'paid_amount' => '300'])->assertSessionHasNoErrors();
        $this->post(route('workshop.repair.status', $job), ['status' => 'in_progress', 'paid_amount' => '200.50'])->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame(500.5, (float) $job->paid_amount);
        $this->assertSame('in_progress', $job->status);
        $this->assertSame(
            [300, 200.5],
            ActivityLog::whereMorphedTo('subject', RepairJob::class)->where('subject_id', $job->id)->where('action', 'payment')->orderBy('id')->get()->map(fn (ActivityLog $log) => $log->properties['received'])->all(),
        );
    }

    public function test_an_amount_above_the_balance_due_is_refused(): void
    {
        $job = $this->job(['repair_charges' => 850, 'paid_amount' => 600]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'received', 'paid_amount' => '250.01'])
            ->assertSessionHasErrors(['paid_amount' => "Only ₹250.00 is due on repair {$job->job_no}."]);

        $this->assertSame(600.0, (float) $job->fresh()->paid_amount);
    }

    public function test_the_same_payment_submitted_twice_is_taken_once(): void
    {
        $job = $this->job(['repair_charges' => 850, 'paid_amount' => 600]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'received', 'paid_amount' => '250'])->assertSessionHasNoErrors();
        $this->post(route('workshop.repair.status', $job), ['status' => 'received', 'paid_amount' => '250'])->assertSessionHasErrors('paid_amount');

        $this->assertSame(850.0, (float) $job->fresh()->paid_amount);
        $this->assertSame(1, ActivityLog::whereMorphedTo('subject', RepairJob::class)->where('subject_id', $job->id)->where('action', 'payment')->count());
    }

    public function test_negative_amounts_are_refused(): void
    {
        $job = $this->job(['paid_amount' => 100]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'in_progress', 'paid_amount' => '-50'])->assertSessionHasErrors('paid_amount');

        $this->assertSame(100.0, (float) $job->fresh()->paid_amount);
        $this->assertSame('received', $job->fresh()->status);
    }

    public function test_delivery_needs_the_job_fully_paid(): void
    {
        $job = $this->job(['status' => 'ready', 'repair_charges' => 850, 'paid_amount' => 500]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'delivered', 'paid_amount' => '100'])
            ->assertSessionHasErrors(['status' => "Collect the ₹250.00 still due before delivering repair {$job->job_no}."]);
        $this->assertSame(500.0, (float) $job->fresh()->paid_amount);

        $this->post(route('workshop.repair.status', $job), ['status' => 'delivered', 'paid_amount' => '350'])->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame('delivered', $job->status);
        $this->assertSame(850.0, (float) $job->paid_amount);
    }

    public function test_a_free_repair_can_be_delivered_without_payment(): void
    {
        $job = $this->job(['status' => 'ready', 'repair_charges' => 0]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'delivered'])->assertSessionHasNoErrors();

        $this->assertSame('delivered', $job->fresh()->status);
    }

    public function test_status_only_moves_forward_and_a_no_op_is_refused(): void
    {
        $job = $this->job(['status' => 'qc']);

        $this->post(route('workshop.repair.status', $job), ['status' => 'in_progress'])->assertSessionHasErrors('status');
        $this->post(route('workshop.repair.status', $job), ['status' => 'qc'])->assertSessionHasErrors('status');
        $this->post(route('workshop.repair.status', $job), ['status' => 'collected'])->assertSessionHasErrors('status');

        $this->assertSame('qc', $job->fresh()->status);
    }

    public function test_a_delivered_job_is_closed(): void
    {
        $job = $this->job(['status' => 'delivered', 'repair_charges' => 500, 'paid_amount' => 500]);

        $this->post(route('workshop.repair.status', $job), ['status' => 'delivered', 'paid_amount' => '10'])
            ->assertSessionHasErrors(['status' => "Repair {$job->job_no} has been delivered and is closed."]);

        $this->assertSame(500.0, (float) $job->fresh()->paid_amount);
    }

    public function test_an_unpaid_undelivered_job_can_be_deleted(): void
    {
        $job = $this->job(['status' => 'in_progress']);

        $this->delete(route('workshop.repair.destroy', $job))->assertSessionHasNoErrors();

        $this->assertModelMissing($job);
        $this->assertTrue(ActivityLog::where('module', 'RepairJob')->where('action', 'delete')->exists());
    }

    public function test_a_job_with_payments_or_delivered_cannot_be_deleted(): void
    {
        $paid = $this->job(['paid_amount' => 100]);
        $delivered = $this->job(['status' => 'delivered', 'repair_charges' => 0]);

        $this->delete(route('workshop.repair.destroy', $paid))
            ->assertSessionHasErrors(['delete' => "Can't delete repair job {$paid->job_no}: payments have been received against it."]);
        $this->delete(route('workshop.repair.destroy', $delivered))
            ->assertSessionHasErrors(['delete' => "Can't delete repair job {$delivered->job_no}: it has been delivered."]);

        $this->assertModelExists($paid);
        $this->assertModelExists($delivered);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validRepair(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => Branch::firstOrFail()->id,
            'customer_id' => Customer::firstOrFail()->id,
            'item_description' => 'Anklet hook replacement',
            'receiving_weight' => '14.25',
            'artisan_id' => User::where('email', 'rahim@jewelerp.in')->firstOrFail()->id,
            'repair_charges' => '450',
            'expected_delivery' => now()->addDays(3)->toDateString(),
            'notes' => 'Customer wants the old hook back',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function job(array $overrides = []): RepairJob
    {
        return RepairJob::create($overrides + [
            'job_no' => 'REP-T'.fake()->unique()->numberBetween(1000, 9999),
            'branch_id' => Branch::firstOrFail()->id,
            'customer_id' => Customer::firstOrFail()->id,
            'item_description' => 'Chain soldering',
            'receiving_weight' => 12,
            'repair_charges' => 500,
            'paid_amount' => 0,
            'status' => 'received',
        ]);
    }
}

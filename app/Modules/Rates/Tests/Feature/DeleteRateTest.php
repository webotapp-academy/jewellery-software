<?php

namespace App\Modules\Rates\Tests\Feature;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeleteRateTest extends TestCase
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

    public function test_the_only_approved_rate_in_effect_cannot_be_deleted(): void
    {
        $only = $this->rate('Silver', '925', 90);

        $this->from(route('rates.index'))
            ->delete(route('rates.destroy', $only))
            ->assertRedirect(route('rates.index'))
            ->assertSessionHasErrors(['delete' => "Can't delete the Silver 925 rate: it is the only approved rate in effect for all branches, so prices would fall to zero. Publish a new rate first, then delete this one."]);

        $this->assertModelExists($only);
        $this->assertEqualsWithDelta(90, MetalRate::latestRate('Silver', '925'), 0.001);
    }

    public function test_the_current_rate_can_be_deleted_when_an_older_approved_rate_takes_over(): void
    {
        $older = $this->rate('Silver', '925', 90, now()->subDay());
        $current = $this->rate('Silver', '925', 92);

        $this->delete(route('rates.destroy', $current))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertModelMissing($current);
        $this->assertEqualsWithDelta(90, MetalRate::latestRate('Silver', '925'), 0.001);
        $this->assertModelExists($older);
        $this->assertTrue(ActivityLog::where('module', 'MetalRates')->where('action', 'delete')->exists());
    }

    public function test_a_global_rate_does_not_count_on_a_branch_rate_to_take_over(): void
    {
        $global = $this->rate('Silver', '925', 90);
        $this->rate('Silver', '925', 91, branchId: Branch::firstOrFail()->id);

        $this->delete(route('rates.destroy', $global))->assertSessionHasErrors('delete');

        $this->assertModelExists($global);
    }

    public function test_a_branch_rate_can_be_deleted_when_the_global_rate_takes_over(): void
    {
        $this->rate('Silver', '925', 90);
        $branchRate = $this->rate('Silver', '925', 91, branchId: Branch::firstOrFail()->id);

        $this->delete(route('rates.destroy', $branchRate))->assertSessionHasNoErrors();

        $this->assertModelMissing($branchRate);
    }

    public function test_pending_and_future_rates_delete_freely(): void
    {
        $future = $this->rate('Silver', '925', 95, now()->addDay());
        $pending = $this->rate('Silver', '925', 96, status: 'pending');

        $this->delete(route('rates.destroy', $future))->assertSessionHasNoErrors();
        $this->delete(route('rates.destroy', $pending))->assertSessionHasNoErrors();

        $this->assertModelMissing($future);
        $this->assertModelMissing($pending);
    }

    public function test_deleting_a_pending_rate_closes_its_open_request(): void
    {
        $pending = $this->rate('Gold', '24K', MetalRate::latestRate('Gold', '24K') + 10, status: 'pending');
        $request = ApprovalRequest::create([
            'type' => 'rate_change',
            'subject_type' => Relation::getMorphAlias(MetalRate::class),
            'subject_id' => $pending->id,
            'requested_by' => $this->admin->id,
            'reason' => 'Rate update request',
        ]);

        $this->delete(route('rates.destroy', $pending))->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame('rejected', $request->status);
        $this->assertSame('Rate entry deleted before a decision.', $request->decision_notes);
        $this->assertNotNull($request->decided_at);
    }

    public function test_deleting_a_24k_rate_also_deletes_the_purities_derived_from_it(): void
    {
        $this->rate('Gold', '9K', 2900, now()->subDay());
        $seeded22K = MetalRate::latestRate('Gold', '22K');
        $base = $this->publishWithDerivedPurities(8000);

        $this->delete(route('rates.destroy', $base))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rate entry for Gold 24K @ ₹8000 and its 5 derived purities deleted.');

        $this->assertModelMissing($base);
        $this->assertSame(0, MetalRate::where('derived_from_id', $base->id)->count());
        $this->assertEqualsWithDelta($seeded22K, MetalRate::latestRate('Gold', '22K'), 0.001);
        $this->assertEqualsWithDelta(2900, MetalRate::latestRate('Gold', '9K'), 0.001);
    }

    public function test_a_24k_rate_is_kept_when_a_purity_derived_from_it_has_no_other_rate(): void
    {
        $base = $this->publishWithDerivedPurities(8000);

        $this->from(route('rates.index'))
            ->delete(route('rates.destroy', $base))
            ->assertSessionHasErrors(['delete' => "Can't delete the Gold 9K rate derived from this 24K entry: it is the only approved rate in effect for all branches, so prices would fall to zero. Publish a new rate first, then delete this one."]);

        $this->assertModelExists($base);
        $this->assertSame(5, MetalRate::where('derived_from_id', $base->id)->count());
    }

    public function test_the_migration_links_derived_purities_published_before_it(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_12_21_120355_link_derived_metal_rates_to_their_24k_rate.php';
        $migration->down();

        $effectiveAt = now()->subHour()->startOfSecond();
        $row = fn (string $purity, float $rate, ?string $notes) => DB::table('metal_rates')->insertGetId([
            'metal_type' => 'Gold', 'purity' => $purity, 'rate_per_gram' => $rate, 'effective_at' => $effectiveAt,
            'status' => 'approved', 'created_by' => $this->admin->id, 'approved_by' => $this->admin->id,
            'notes' => $notes, 'created_at' => $effectiveAt, 'updated_at' => $effectiveAt,
        ]);
        $baseId = $row('24K', 8000, null);
        $derivedId = $row('22K', 7333.6, 'Auto-calculated from 24K rate');
        $typedId = $row('18K', 6000, null);

        $migration->up();

        $this->assertSame($baseId, MetalRate::findOrFail($derivedId)->derived_from_id);
        $this->assertNull(MetalRate::findOrFail($typedId)->derived_from_id);
        $this->assertSame(0, MetalRate::whereNotNull('derived_from_id')->whereKeyNot($derivedId)->count());
    }

    private function publishWithDerivedPurities(float $rate): MetalRate
    {
        $this->post(route('rates.store'), [
            'metal_type' => 'Gold', 'purity' => '24K', 'rate_per_gram' => $rate,
            'effective_at' => now()->subMinute()->format('Y-m-d\\TH:i'), 'auto_calculate_purities' => '1',
        ])->assertSessionHasNoErrors();

        return MetalRate::where('purity', '24K')->latest('id')->firstOrFail();
    }

    private function rate(string $metal, string $purity, float $rate, mixed $effectiveAt = null, string $status = 'approved', ?int $branchId = null): MetalRate
    {
        return MetalRate::create([
            'branch_id' => $branchId,
            'metal_type' => $metal,
            'purity' => $purity,
            'rate_per_gram' => $rate,
            'effective_at' => $effectiveAt ?? now()->subMinute(),
            'status' => $status,
            'created_by' => $this->admin->id,
            'approved_by' => $status === 'approved' ? $this->admin->id : null,
        ]);
    }
}

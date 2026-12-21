<?php

namespace App\Modules\Rates\Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LatestRateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
    }

    public function test_repeated_lookups_in_one_request_hit_the_database_once(): void
    {
        MetalRate::forgetLatestRates();
        DB::enableQueryLog();

        $first = MetalRate::latestRate('Gold', '22K');
        foreach (range(1, 20) as $piece) {
            $this->assertSame($first, MetalRate::latestRate('Gold', '22K'));
        }

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_a_rate_written_in_the_same_request_is_seen_straight_away(): void
    {
        $before = MetalRate::latestRate('Silver', '925');
        $this->assertSame(0.0, $before);

        $rate = $this->rate(91.25);
        $this->assertSame(91.25, MetalRate::latestRate('Silver', '925'));

        $rate->delete();
        $this->assertSame(0.0, MetalRate::latestRate('Silver', '925'));
    }

    public function test_a_branch_rate_wins_over_the_global_rate_for_that_branch_only(): void
    {
        $branch = Branch::firstOrFail();
        $this->rate(90);
        $this->rate(93, branchId: $branch->id, effectiveAt: now()->subHour());

        $this->assertSame(93.0, MetalRate::latestRate('Silver', '925', $branch->id));
        $this->assertSame(90.0, MetalRate::latestRate('Silver', '925'));
    }

    public function test_pending_and_future_rates_are_ignored(): void
    {
        $this->rate(90);
        $this->rate(120, status: 'pending');
        $this->rate(130, effectiveAt: now()->addHour());

        $this->assertSame(90.0, MetalRate::latestRate('Silver', '925'));
    }

    public function test_the_rates_page_and_layout_read_each_rate_once(): void
    {
        $this->actingAs($this->admin);
        DB::enableQueryLog();

        $this->get(route('rates.index'))->assertOk();

        $rateQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], '"rate_per_gram" from "metal_rates"'));
        $this->assertCount(7, $rateQueries, 'Seven distinct rates are shown; the header repeats three of them.');
    }

    public function test_the_covering_index_exists(): void
    {
        $indexes = collect(Schema::getIndexes('metal_rates'))->keyBy('name');

        $this->assertTrue($indexes->has('metal_rates_latest_rate_index'));
        $this->assertSame(['metal_type', 'purity', 'status', 'branch_id', 'effective_at'], $indexes['metal_rates_latest_rate_index']['columns']);
    }

    private function rate(float $rate, string $status = 'approved', ?int $branchId = null, mixed $effectiveAt = null): MetalRate
    {
        return MetalRate::create([
            'branch_id' => $branchId,
            'metal_type' => 'Silver',
            'purity' => '925',
            'rate_per_gram' => $rate,
            'effective_at' => $effectiveAt ?? now()->subMinute(),
            'status' => $status,
            'created_by' => $this->admin->id,
            'approved_by' => $status === 'approved' ? $this->admin->id : null,
        ]);
    }
}

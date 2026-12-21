<?php

namespace App\Modules\Rates\Tests\Feature;

use App\Modules\Admin\Actions\ApplyApprovalDecision;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Rates\Actions\SyncLiveRates;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Rates\Support\LiveRatesUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LiveRateSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private float $gold24;

    private float $silver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($this->admin);
        $this->gold24 = MetalRate::latestRate('Gold', '24K');
        $this->silver = MetalRate::latestRate('Silver', '999');
    }

    public function test_domestic_rates_close_to_the_current_ones_are_published_at_once(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold($this->gold24 + 50), domesticSilver: $this->domesticSilver($this->silver + 1));
        $before = MetalRate::count();

        $this->from(route('rates.index'))
            ->post(route('rates.sync'), ['city' => 'mumbai'])
            ->assertRedirect(route('rates.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame($before + 7, MetalRate::count());
        $this->assertSame(['approved'], MetalRate::latest('id')->take(7)->pluck('status')->unique()->values()->all());
        $this->assertEqualsWithDelta($this->gold24 + 50, MetalRate::latestRate('Gold', '24K'), 0.001);
        $this->assertEqualsWithDelta(round(($this->gold24 + 50) * 0.5833, 2), MetalRate::latestRate('Gold', '14K'), 0.001);
        $this->assertEqualsWithDelta($this->silver + 1, MetalRate::latestRate('Silver', '999'), 0.001);
        $this->assertSame($this->admin->id, MetalRate::latest('id')->first()->created_by);
        $this->assertSame(0, ApprovalRequest::whereMorphedTo('subject', MetalRate::class)->count());
        $this->assertTrue(ActivityLog::where('action', 'sync_api')->exists());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'gold-rate-today-in-mumbai'));
    }

    public function test_a_jump_of_more_than_ten_percent_is_held_for_approval_with_its_derived_purities(): void
    {
        $jumped = round($this->gold24 * 1.2, 2);
        $this->fakeFeeds(domestic: $this->domesticGold($jumped), domesticSilver: $this->domesticSilver($this->silver));

        $this->post(route('rates.sync'), ['city' => 'guwahati'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success')
            ->assertSessionHas('info');

        $this->assertEqualsWithDelta($this->gold24, MetalRate::latestRate('Gold', '24K'), 0.001, 'The jumped rate must not take effect.');
        $this->assertEqualsWithDelta($this->silver, MetalRate::latestRate('Silver', '999'), 0.001, 'Silver within 10% is published.');

        $pending = MetalRate::where('status', 'pending')->orderBy('id')->get();
        $this->assertSame(['24K', '22K', '18K', '20K', '14K', '9K'], $pending->pluck('purity')->all());

        $request = ApprovalRequest::whereMorphedTo('subject', MetalRate::class)->sole();
        $this->assertSame($pending->first()->id, $request->subject_id);
        $this->assertSame($pending->skip(1)->pluck('id')->values()->all(), $request->payload['linked_rate_ids']);
        $this->assertSame($this->admin->id, $request->requested_by);
        $this->assertSame('pending', $request->status);
    }

    public function test_nothing_is_published_when_every_feed_fails(): void
    {
        $this->fakeFeeds();
        $before = MetalRate::count();

        $this->from(route('rates.index'))
            ->post(route('rates.sync'), ['city' => 'guwahati'])
            ->assertRedirect(route('rates.index'))
            ->assertSessionHasErrors('api');

        $this->assertSame($before, MetalRate::count());
        $this->assertEqualsWithDelta($this->gold24, MetalRate::latestRate('Gold', '24K'), 0.001);
    }

    public function test_a_domestic_page_missing_a_purity_falls_back_to_the_spot_feed(): void
    {
        $domestic = $this->domesticGold($this->gold24);
        $domestic = str_replace('"EIGHTEEN":', '"EIGHTEEN_X":', $domestic);
        $this->fakeFeeds(domestic: $domestic, spotGold: ['price' => 2400], spotSilver: ['price' => 30], fx: ['rates' => ['INR' => 88]]);

        $this->post(route('rates.sync'), ['city' => 'guwahati'])->assertSessionHasNoErrors();

        $expected = round(2400 * 88 / 31.1034768 * 1.168, 2);
        $source = MetalRate::latest('id')->where('purity', '24K')->first();
        $this->assertEqualsWithDelta($expected, (float) $source->rate_per_gram, 0.001);
        $this->assertStringContainsString('Spot', $source->notes);
    }

    public function test_zero_or_text_prices_count_as_a_failed_feed(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold(0), spotGold: ['price' => 'n/a'], fx: ['rates' => ['INR' => 88]]);
        $before = MetalRate::count();

        $this->post(route('rates.sync'), ['city' => 'guwahati'])->assertSessionHasErrors('api');

        $this->assertSame($before, MetalRate::count());
    }

    public function test_silver_is_skipped_rather_than_guessed_when_no_feed_prices_it(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold($this->gold24));
        $silverRows = MetalRate::where('metal_type', 'Silver')->count();

        $this->post(route('rates.sync'), ['city' => 'guwahati'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('info', 'Silver was not updated: no feed gave a usable silver price.');

        $this->assertSame($silverRows, MetalRate::where('metal_type', 'Silver')->count());
        $this->assertEqualsWithDelta($this->silver, MetalRate::latestRate('Silver', '999'), 0.001);
    }

    public function test_unknown_city_and_branch_are_refused(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold($this->gold24));
        $before = MetalRate::count();

        $this->post(route('rates.sync'), ['city' => 'atlantis'])->assertSessionHasErrors('city');
        $this->post(route('rates.sync'), ['city' => 'guwahati', 'branch_id' => 999999])->assertSessionHasErrors('branch_id');

        $this->assertSame($before, MetalRate::count());
        Http::assertNothingSent();
    }

    public function test_a_scheduled_sync_without_a_user_raises_the_request_in_an_admins_name(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold(round($this->gold24 * 0.8, 2)));

        $result = app(SyncLiveRates::class)->handle('guwahati');

        $this->assertArrayHasKey('Gold 24K', $result['pending']);
        $request = ApprovalRequest::whereMorphedTo('subject', MetalRate::class)->sole();
        $this->assertSame($this->admin->id, $request->requested_by);
        $this->assertNull(MetalRate::find($request->subject_id)->created_by);
    }

    public function test_the_admin_can_approve_a_rate_held_by_a_scheduled_sync_on_the_approvals_screen(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold(round($this->gold24 * 0.8, 2)));
        app(SyncLiveRates::class)->handle('guwahati');
        $request = ApprovalRequest::whereMorphedTo('subject', MetalRate::class)->sole();

        app(ApplyApprovalDecision::class)->handle($request, true, null, $this->admin);

        $this->assertTrue($request->payload['raised_by_system']);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('approved', MetalRate::find($request->subject_id)->status);
    }

    public function test_a_user_cannot_approve_a_rate_held_by_their_own_manual_sync(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold(round($this->gold24 * 1.2, 2)));
        $this->post(route('rates.sync'), ['city' => 'guwahati'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('info', fn (string $message): bool => str_contains($message, 'another manager or admin has to approve them'));
        $request = ApprovalRequest::whereMorphedTo('subject', MetalRate::class)->sole();

        try {
            app(ApplyApprovalDecision::class)->handle($request, true, null, $this->admin);
            $this->fail('Approving your own sync request should be refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('because you raised it', $exception->errors()['approval'][0]);
        }

        $this->assertFalse($request->payload['raised_by_system']);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_the_console_command_reports_held_rates(): void
    {
        $this->fakeFeeds(domestic: $this->domesticGold(round($this->gold24 * 1.5, 2)));

        $this->artisan('rates:sync', ['--city' => 'guwahati'])
            ->expectsOutputToContain('held for approval')
            ->assertExitCode(0);

        $this->assertEqualsWithDelta($this->gold24, MetalRate::latestRate('Gold', '24K'), 0.001);
    }

    public function test_the_console_command_fails_when_feeds_are_down(): void
    {
        $this->fakeFeeds();
        $before = MetalRate::count();

        $this->artisan('rates:sync')->assertExitCode(1);

        $this->assertSame($before, MetalRate::count());
    }

    public function test_the_action_reports_unavailable_feeds_with_a_user_facing_message(): void
    {
        $this->fakeFeeds();

        $this->expectException(LiveRatesUnavailable::class);
        $this->expectExceptionMessage('no rates were published');

        app(SyncLiveRates::class)->handle('guwahati', null, $this->admin->id);
    }

    /**
     * Unlisted URLs answer 500, so a feed left out here counts as down.
     *
     * @param  array<string, mixed>|null  $spotGold
     * @param  array<string, mixed>|null  $spotSilver
     * @param  array<string, mixed>|null  $fx
     */
    private function fakeFeeds(?string $domestic = null, ?string $domesticSilver = null, ?array $spotGold = null, ?array $spotSilver = null, ?array $fx = null): void
    {
        Http::fake([
            'groww.in/gold-rates/*' => $domestic === null ? Http::response('down', 500) : Http::response($domestic),
            'groww.in/silver-rates/*' => $domesticSilver === null ? Http::response('down', 500) : Http::response($domesticSilver),
            'api.gold-api.com/price/XAU' => $spotGold === null ? Http::response([], 500) : Http::response($spotGold),
            'api.gold-api.com/price/XAG' => $spotSilver === null ? Http::response([], 500) : Http::response($spotSilver),
            'open.er-api.com/*' => $fx === null ? Http::response([], 500) : Http::response($fx),
        ]);
    }

    private function domesticGold(float $gold24): string
    {
        return $this->nextDataPage(['props' => ['pageProps' => ['goldRateData' => ['physicalGoldRate' => [
            'guwahati' => ['price' => ['TWENTY_FOUR' => $gold24, 'TWENTY_TWO' => round($gold24 * 0.9167, 2), 'EIGHTEEN' => round($gold24 * 0.75, 2)]],
            'india' => ['price' => ['TWENTY_FOUR' => $gold24, 'TWENTY_TWO' => round($gold24 * 0.9167, 2), 'EIGHTEEN' => round($gold24 * 0.75, 2)]],
        ]]]]]);
    }

    private function domesticSilver(float $silver): string
    {
        return $this->nextDataPage(['props' => ['pageProps' => ['cityRates' => [
            ['slug' => 'guwahati', 'city' => 'Guwahati', 'todayPrice' => $silver],
            ['slug' => 'mumbai', 'city' => 'Mumbai', 'todayPrice' => $silver],
        ]]]]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nextDataPage(array $data): string
    {
        return '<html><body><script id="__NEXT_DATA__" type="application/json">'.json_encode($data).'</script></body></html>';
    }
}

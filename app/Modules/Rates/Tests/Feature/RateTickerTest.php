<?php

namespace App\Modules\Rates\Tests\Feature;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateTickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_header_shows_approved_rates(): void
    {
        $rate = MetalRate::latestRate('Gold', '24K');
        $this->assertGreaterThan(0, $rate, 'Seed data should include an approved 24K rate.');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeText('24K: '.CurrencyFormatter::inr($rate).'/g');
    }

    public function test_missing_rates_read_not_set_instead_of_zero(): void
    {
        MetalRate::query()->update(['status' => 'pending_approval']);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeText('₹0/g')
            ->assertSeeText('24K: Not set')
            ->assertSeeText('Silver: Not set');

        $this->get(route('pos.index'))->assertOk();
    }
}

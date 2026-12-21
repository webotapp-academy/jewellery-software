<?php

namespace App\Modules\Workshop\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Workshop\Models\CustomOrder;
use App\Modules\Workshop\Models\ManufacturingOrder;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkshopPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_status_selects_offer_only_the_allowed_next_states(): void
    {
        $this->actingAs($this->user('admin@jewelerp.in'))
            ->get(route('workshop.index'))
            ->assertOk()
            // Seeded job is at stone_setting, order in production, repair in progress.
            ->assertDontSee('value="metal_issued"', false)
            ->assertSee('value="polishing"', false)
            ->assertDontSee('value="approved"', false)
            ->assertSee('value="ready"', false)
            ->assertSee('value="cancelled"', false)
            ->assertDontSee('value="received"', false);
    }

    public function test_delete_buttons_show_only_for_records_that_can_be_deleted(): void
    {
        $this->actingAs($this->user('admin@jewelerp.in'))
            ->get(route('workshop.index'))
            ->assertDontSee($this->formAction('workshop.mfg.destroy', ManufacturingOrder::firstOrFail()), false)
            ->assertDontSee($this->formAction('workshop.custom.destroy', CustomOrder::firstOrFail()), false)
            ->assertSee($this->formAction('workshop.repair.destroy', RepairJob::firstOrFail()), false);
    }

    public function test_enforced_roles_see_only_their_forms_and_no_delete_or_cancel(): void
    {
        Setting::set(Permissions::SETTING_KEY, '1');

        $this->actingAs($this->user('rahim@jewelerp.in'))
            ->get(route('workshop.index'))
            ->assertOk()
            ->assertSee($this->formAction('workshop.mfg.store'), false)
            ->assertSee($this->formAction('workshop.repair.store'), false)
            ->assertDontSee($this->formAction('workshop.custom.store'), false)
            ->assertDontSee($this->formAction('workshop.custom.status', CustomOrder::firstOrFail()), false)
            ->assertDontSee($this->formAction('workshop.repair.destroy', RepairJob::firstOrFail()), false);

        $this->actingAs($this->user('ananya@jewelerp.in'))
            ->get(route('workshop.index'))
            ->assertOk()
            ->assertSee($this->formAction('workshop.custom.status', CustomOrder::firstOrFail()), false)
            ->assertDontSee('value="cancelled"', false);
    }

    public function test_lists_are_paginated(): void
    {
        $branch = Branch::firstOrFail();
        foreach (range(1, 16) as $number) {
            ManufacturingOrder::create([
                'job_no' => "MFG-PAGE-{$number}",
                'branch_id' => $branch->id,
                'design_name' => "Paged design {$number}",
                'issued_weight' => 10,
            ]);
        }

        $this->actingAs($this->user('admin@jewelerp.in'))
            ->get(route('workshop.index'))
            ->assertSee('MFG-PAGE-16')
            ->assertDontSee('MFG-2026-001')
            ->assertSee('mfg_page=2', false);
    }

    /**
     * The form's action attribute, so /repairs/1 doesn't match inside /repairs/1/status.
     */
    private function formAction(string $routeName, mixed ...$parameters): string
    {
        return 'action="'.route($routeName, $parameters).'"';
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }
}

<?php

namespace App\Modules\Settings\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_settings_page_reads_every_setting_in_one_query(): void
    {
        Setting::set('tagline', 'Since 1985');
        $settingsQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$settingsQueries): void {
            if (str_contains($query->sql, '"settings"') && in_array('default_gst_rate', $query->bindings, true)) {
                $settingsQueries[] = $query->sql;
            }
        });

        $response = $this->get(route('settings.index'))->assertOk();

        $this->assertCount(1, $settingsQueries);
        $this->assertSame('Since 1985', $response->viewData('settings')['tagline']);
        $this->assertSame('3.0', $response->viewData('settings')['default_gst_rate']);
    }

    public function test_text_with_an_ampersand_is_encoded_once_so_saving_does_not_grow_it(): void
    {
        Setting::set('tagline', 'Gold & Diamonds');

        $this->get(route('settings.index'))
            ->assertOk()
            ->assertSee('value="Gold &amp; Diamonds"', false)
            ->assertDontSee('&amp;amp;', false);

        $this->from(route('settings.index'))->post(route('settings.update'), [
            'business_name' => '',
            'tagline' => 'Tom & Jerry <b>',
            'default_rate_city' => 'mumbai',
            'default_making_type' => 'percentage',
            'default_gst_rate' => '3',
        ])->assertSessionHasErrors('business_name');

        $this->get(route('settings.index'))
            ->assertSee('value="Tom &amp; Jerry &lt;b&gt;"', false)
            ->assertDontSee('&amp;amp;', false);
    }

    public function test_saves_the_profile_and_audits_it(): void
    {
        $this->post(route('settings.update'), [
            'business_name' => 'Royal Heritage Jewellers',
            'default_rate_city' => 'mumbai',
            'default_making_type' => 'percentage',
            'default_gst_rate' => '3',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Royal Heritage Jewellers', Setting::get('business_name'));
        $this->assertSame('percentage', Setting::get('default_making_type'));
        $this->assertSame('0', Setting::get(Permissions::SETTING_KEY));
        $this->assertDatabaseHas('activity_logs', ['module' => 'Settings', 'action' => 'update']);
    }

    public function test_rejects_values_outside_the_offered_choices(): void
    {
        $this->post(route('settings.update'), [
            'business_name' => 'Royal Heritage Jewellers',
            'default_rate_city' => 'atlantis',
            'default_making_type' => 'per_piece',
            'default_gst_rate' => '150',
            'default_wastage_pct' => '-1',
        ])->assertSessionHasErrors(['default_rate_city', 'default_making_type', 'default_gst_rate', 'default_wastage_pct']);

        $this->assertNull(Setting::get('default_making_type'));
        $this->assertNotSame('Royal Heritage Jewellers', Setting::get('business_name'));
    }

    public function test_turning_enforcement_on_and_off_is_audited(): void
    {
        $this->post(route('settings.update'), ['business_name' => 'JewelERP', Permissions::SETTING_KEY => '1'])->assertSessionHasNoErrors();
        $this->post(route('settings.update'), ['business_name' => 'JewelERP', Permissions::SETTING_KEY => '0'])->assertSessionHasNoErrors();

        $this->assertSame('0', Setting::get(Permissions::SETTING_KEY));
        $this->assertSame(2, ActivityLog::where('module', 'Settings')->where('action', 'role_permissions')->count());
    }
}

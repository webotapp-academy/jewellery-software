<?php

namespace App\Modules\Crm\Tests\Feature;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\MarketingCampaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    public function test_campaign_is_logged_not_sent_with_audience_count(): void
    {
        $this->post(route('crm.campaigns.store'), $this->payload(['target_group' => 'vip']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Campaign 'Diwali offer' logged for 1 customers (whatsapp). No messages are sent from this app.");

        $campaign = MarketingCampaign::where('title', 'Diwali offer')->firstOrFail();
        $this->assertSame('logged', $campaign->status);
        $this->assertSame(1, $campaign->sent_count);
        $this->assertDatabaseHas('activity_logs', ['action' => 'campaign', 'description' => "Logged campaign 'Diwali offer' for 1 customers via whatsapp"]);
    }

    public function test_birthday_window_audience_counts_only_customers_in_the_window(): void
    {
        $this->travelTo(now()->setDate(2027, 6, 10)->startOfDay());
        Customer::create(['customer_code' => 'C-IN', 'name' => 'In Window', 'phone' => '9000000010', 'group_tier' => 'standard', 'dob' => '1990-06-14']);
        Customer::create(['customer_code' => 'C-OUT', 'name' => 'Out Of Window', 'phone' => '9000000011', 'group_tier' => 'standard', 'dob' => '1990-06-25']);

        $this->post(route('crm.campaigns.store'), $this->payload(['target_group' => 'birthday_7days', 'occasion' => 'birthday']))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, MarketingCampaign::where('title', 'Diwali offer')->value('sent_count'));
    }

    public function test_unknown_audience_occasion_or_channel_is_rejected(): void
    {
        $this->post(route('crm.campaigns.store'), $this->payload(['target_group' => 'platinum', 'occasion' => 'holi', 'channel' => 'fax']))
            ->assertSessionHasErrors(['target_group', 'occasion', 'channel']);

        $this->assertDatabaseMissing('marketing_campaigns', ['title' => 'Diwali offer']);
    }

    public function test_direct_greeting_is_logged_without_the_phone_number_in_the_audit_trail(): void
    {
        $customer = Customer::where('customer_code', 'CUST-001')->firstOrFail();

        $this->post(route('crm.campaigns.direct'), [
            'customer_id' => $customer->id,
            'occasion' => 'birthday',
            'channel' => 'sms',
            'message' => 'Happy birthday!',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertDatabaseHas('marketing_campaigns', ['title' => 'Direct Birthday Greeting — Priya Singhania', 'status' => 'logged', 'sent_count' => 1]);

        $audit = ActivityLog::where('action', 'direct_greeting')->firstOrFail();
        $this->assertStringNotContainsString($customer->phone, $audit->description);
        $this->assertStringNotContainsString((string) $customer->email, $audit->description);
    }

    public function test_direct_greeting_requires_an_existing_customer(): void
    {
        $this->post(route('crm.campaigns.direct'), ['customer_id' => 999, 'occasion' => 'birthday', 'channel' => 'sms', 'message' => 'Hi'])
            ->assertSessionHasErrors('customer_id');
    }

    public function test_crm_page_presents_history_as_logged(): void
    {
        $this->get(route('crm.index'))
            ->assertOk()
            ->assertSee('Recent Logged Campaigns')
            ->assertSee('Logged for 148')
            ->assertDontSee('Sent to 148')
            ->assertSee('Log Campaign')
            ->assertDontSee('Dispatch Campaign');
    }

    public function test_campaign_delete_needs_manage_permission_when_enforced(): void
    {
        $campaign = MarketingCampaign::firstOrFail();

        Setting::set(Permissions::SETTING_KEY, '1');
        $this->actingAs(User::where('email', 'cashier@jewelerp.in')->firstOrFail());
        $this->delete(route('crm.campaigns.destroy', $campaign))->assertForbidden();
        $this->assertModelExists($campaign);

        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->delete(route('crm.campaigns.destroy', $campaign))->assertRedirect();
        $this->assertModelMissing($campaign);
        $this->assertDatabaseHas('activity_logs', ['action' => 'delete_campaign']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Diwali offer',
            'channel' => 'whatsapp',
            'occasion' => 'diwali',
            'target_group' => 'all',
            'message' => 'Happy Diwali!',
        ];
    }
}

<?php

namespace App\Modules\Crm\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\MarketingCampaign;

/**
 * Records a one-to-one greeting. Like campaigns, nothing is sent from the app; the audit line
 * names the customer but never their phone number or email.
 */
class LogDirectGreeting
{
    /**
     * @param  array{customer_id: int|numeric-string, occasion: string, channel: string, message: string}  $data
     */
    public function handle(array $data): MarketingCampaign
    {
        $customer = Customer::findOrFail($data['customer_id']);
        $occasionLabel = ucfirst(str_replace('_', ' ', $data['occasion']));

        $campaign = MarketingCampaign::create([
            'title' => "Direct {$occasionLabel} Greeting — {$customer->name}",
            'channel' => $data['channel'],
            'occasion' => $data['occasion'],
            'target_group' => $customer->group_tier,
            'message' => $data['message'],
            'status' => MarketingCampaign::STATUS_LOGGED,
            'sent_count' => 1,
        ]);

        AuditService::log('CRM', 'direct_greeting', "Logged {$occasionLabel} greeting for {$customer->name} ({$customer->customer_code}) via {$data['channel']}", $campaign);

        return $campaign;
    }
}

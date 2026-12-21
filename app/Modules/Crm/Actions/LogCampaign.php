<?php

namespace App\Modules\Crm\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\MarketingCampaign;

/**
 * Records a campaign and how many customers it targets. Nothing is sent: the app has no SMS,
 * WhatsApp or email integration, so the campaign is stored as "logged".
 */
class LogCampaign
{
    /**
     * @param  array{title: string, channel: string, occasion: string, target_group: string, message: string}  $data
     */
    public function handle(array $data): MarketingCampaign
    {
        $audienceCount = $this->audienceCount($data['target_group']);

        $campaign = MarketingCampaign::create([
            'title' => $data['title'],
            'channel' => $data['channel'],
            'occasion' => $data['occasion'],
            'target_group' => $data['target_group'],
            'message' => $data['message'],
            'status' => MarketingCampaign::STATUS_LOGGED,
            'sent_count' => $audienceCount,
        ]);

        AuditService::log('CRM', 'campaign', "Logged campaign '{$campaign->title}' for {$audienceCount} customers via {$campaign->channel}", $campaign);

        return $campaign;
    }

    /**
     * Customers in a whitelisted audience (MarketingCampaign::TARGET_GROUPS).
     */
    public function audienceCount(string $targetGroup): int
    {
        foreach (['birthday', 'anniversary'] as $eventType) {
            if (str_starts_with($targetGroup, $eventType.'_')) {
                return Customer::upcomingEventsQuery($eventType, substr($targetGroup, strlen($eventType) + 1))->count();
            }
        }

        if ($targetGroup === 'all') {
            return Customer::count();
        }

        return Customer::where('group_tier', $targetGroup)->count();
    }
}

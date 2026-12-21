<?php

namespace App\Modules\Crm\Actions;

use App\Modules\Core\Support\AuditService;
use App\Modules\Crm\Models\MarketingCampaign;

class DeleteCampaign
{
    public function handle(MarketingCampaign $campaign): void
    {
        $campaign->delete();

        AuditService::log('CRM', 'delete_campaign', "Deleted campaign {$campaign->title}");
    }
}

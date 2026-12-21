<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Crm\Actions\DeleteCampaign;
use App\Modules\Crm\Actions\LogCampaign;
use App\Modules\Crm\Actions\LogDirectGreeting;
use App\Modules\Crm\Http\Requests\StoreCampaignRequest;
use App\Modules\Crm\Http\Requests\StoreDirectGreetingRequest;
use App\Modules\Crm\Models\MarketingCampaign;
use Illuminate\Http\RedirectResponse;

class CampaignController extends Controller
{
    public function store(StoreCampaignRequest $request, LogCampaign $logCampaign): RedirectResponse
    {
        $campaign = $logCampaign->handle($request->validated());

        return back()->with('success', "Campaign '{$campaign->title}' logged for {$campaign->sent_count} customers ({$campaign->channel}). No messages are sent from this app.");
    }

    public function storeDirectGreeting(StoreDirectGreetingRequest $request, LogDirectGreeting $logDirectGreeting): RedirectResponse
    {
        $campaign = $logDirectGreeting->handle($request->validated());

        return back()->with('success', "Greeting logged: {$campaign->title} ({$campaign->channel}). No messages are sent from this app.");
    }

    public function destroy(MarketingCampaign $campaign, DeleteCampaign $deleteCampaign): RedirectResponse
    {
        $deleteCampaign->handle($campaign);

        return back()->with('success', "Campaign {$campaign->title} deleted successfully.");
    }
}

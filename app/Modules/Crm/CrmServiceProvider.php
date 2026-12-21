<?php

namespace App\Modules\Crm;

use App\Modules\Core\ModuleServiceProvider;
use App\Modules\Core\Support\BusinessIdentityComposer;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\CustomerFeedback;
use App\Modules\Crm\Models\CustomerWishlist;
use App\Modules\Crm\Models\LoyaltyTransaction;
use App\Modules\Crm\Models\MarketingCampaign;
use Illuminate\Support\Facades\View;

class CrmServiceProvider extends ModuleServiceProvider
{
    protected string $viewNamespace = 'crm';

    protected array $morphMap = [
        'customer' => Customer::class,
        'customer_feedback' => CustomerFeedback::class,
        'customer_wishlist' => CustomerWishlist::class,
        'loyalty_transaction' => LoyaltyTransaction::class,
        'marketing_campaign' => MarketingCampaign::class,
    ];

    public function boot(): void
    {
        parent::boot();

        View::composer('crm::index', BusinessIdentityComposer::class);
    }
}

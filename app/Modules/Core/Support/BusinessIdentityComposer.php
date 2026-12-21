<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\View\View;
use Throwable;

/**
 * Gives a view $businessName and $businessTagline from Showroom Settings. Registered only on the views that
 * print the business identity (layout, login, invoice, labels, CRM greetings), not on every partial.
 */
class BusinessIdentityComposer
{
    public function compose(View $view): void
    {
        try {
            $settings = Setting::whereIn('key', ['business_name', 'tagline'])->pluck('value', 'key');
        } catch (Throwable) {
            $settings = collect(); // settings table not migrated yet
        }

        $view->with('businessName', $settings->get('business_name') ?: 'JewelERP');
        $view->with('businessTagline', $settings->get('tagline') ?: 'Jewellery Suite');
    }
}

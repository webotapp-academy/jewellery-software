<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Core\Authorization\Permissions;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Settings\Actions\UpdateSettings;
use App\Modules\Settings\Http\Requests\UpdateSettingsRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class SettingsController extends Controller
{
    /** Shown until the owner saves their own values. */
    public const DEFAULTS = [
        'business_name' => 'JewelERP Showroom',
        'tagline' => 'Fine Jewellery & Bullion Suite',
        'phone' => '+91 22 2345 6789',
        'email' => 'contact@jewelerp.in',
        'address' => '142 Sheikh Memon Street, Zaveri Bazaar, Mumbai',
        'gstin' => '27AABCS1429B1Z5',
        'pan_number' => 'ABCPS1234D',
        'hallmark_center' => 'BIS Mumbai Assaying & Hallmarking Center',
        'default_rate_city' => 'guwahati',
        'default_making_type' => 'per_gram',
        'default_making_rate' => '650',
        'default_wastage_pct' => '2.0',
        'default_gst_rate' => '3.0',
        'currency_symbol' => '₹',
        Permissions::SETTING_KEY => '0',
    ];

    public function index(): View
    {
        $settings = Setting::many(self::DEFAULTS);

        return view('settings::index', compact('settings'));
    }

    public function update(UpdateSettingsRequest $request, UpdateSettings $updateSettings): RedirectResponse
    {
        $updateSettings->handle($request->validated(), $request->boolean(Permissions::SETTING_KEY), $request->user());

        return back()->with('success', 'Showroom settings & business profile updated successfully!');
    }
}

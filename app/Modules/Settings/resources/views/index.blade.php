@extends('core::layouts.app')

@section('header', 'Business & Showroom Settings')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-xs">
        <div class="border-b border-slate-100 pb-4 mb-5">
            <h2 class="text-base font-bold text-slate-900">Showroom Identity & Business Profile</h2>
            <p class="text-xs text-slate-500 mt-0.5">Change your jewellery showroom name, branding, tax registration, and billing defaults.</p>
        </div>

        <form action="{{ route('settings.update') }}" method="POST" class="space-y-4 text-xs">
            @csrf

            <!-- Business Name & Tagline -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-input id="settings-business-name" label="Showroom / business name" name="business_name" value="{{ $settings['business_name'] }}" required placeholder="e.g. Shree Ganesh Jewels" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-semibold" />
                <x-input id="settings-tagline" label="Brand tagline" name="tagline" value="{{ $settings['tagline'] }}" placeholder="e.g. Pure Gold & Diamond Craftsmanship" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" />
            </div>

            <!-- Contact & Legal -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2">
                <x-input id="settings-phone" label="Phone number" type="tel" name="phone" value="{{ $settings['phone'] }}" placeholder="+91 98200 11223" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" />
                <x-input id="settings-email" label="Official email" type="email" name="email" value="{{ $settings['email'] }}" placeholder="info@jewellers.com" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" />
                <x-input id="settings-gstin" label="GSTIN" name="gstin" value="{{ $settings['gstin'] }}" placeholder="27AABCS1429B1Z5" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs font-mono" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-input id="settings-pan" label="PAN number" name="pan_number" value="{{ $settings['pan_number'] }}" placeholder="ABCPS1234D" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs font-mono" />
                <x-input id="settings-hallmark-center" label="BIS hallmarking centre" name="hallmark_center" value="{{ $settings['hallmark_center'] }}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" />
            </div>

            <x-textarea id="settings-address" label="Showroom address (printed on invoices)" name="address" rows="2" placeholder="Street, market, city, state" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs">{{ $settings['address'] }}</x-textarea>

            <!-- Defaults & Configuration -->
            <div class="border-t border-slate-100 pt-4 mt-2">
                <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-3">POS, City Market & Pricing Defaults</h3>
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    <x-select id="settings-rate-city" label="Live rate city" name="default_rate_city" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-semibold">
                        @foreach(\App\Modules\Rates\Support\LiveMetalRateService::CITIES as $cSlug => $cName)
                            <option value="{{ $cSlug }}" {{ ($settings['default_rate_city'] ?? 'guwahati') === $cSlug ? 'selected' : '' }}>{{ $cName }}</option>
                        @endforeach
                    </x-select>
                    <x-select id="settings-making-type" label="Default making type" name="default_making_type" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs">
                        <option value="per_gram" {{ $settings['default_making_type'] === 'per_gram' ? 'selected' : '' }}>₹ / Gram</option>
                        <option value="percentage" {{ $settings['default_making_type'] === 'percentage' ? 'selected' : '' }}>% of Gold</option>
                        <option value="fixed" {{ $settings['default_making_type'] === 'fixed' ? 'selected' : '' }}>Fixed ₹</option>
                    </x-select>
                    <x-input id="settings-making-rate" label="Default making rate" type="number" min="0" step="0.01" inputmode="decimal" name="default_making_rate" value="{{ $settings['default_making_rate'] }}" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs" />
                    <x-input id="settings-wastage" label="Default wastage %" type="number" min="0" step="0.1" inputmode="decimal" name="default_wastage_pct" value="{{ $settings['default_wastage_pct'] }}" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs" />
                    <x-input id="settings-gst" label="Default GST %" type="number" min="0" step="0.1" inputmode="decimal" name="default_gst_rate" value="{{ $settings['default_gst_rate'] }}" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs" />
                </div>
            </div>

            <fieldset class="border-t border-slate-100 pt-4">
                <legend class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Access control</legend>
                <input type="hidden" name="enforce_role_permissions" value="0">
                <label for="settings-enforce-roles" class="flex items-start gap-2.5 text-slate-700">
                    <input id="settings-enforce-roles" type="checkbox" name="enforce_role_permissions" value="1" @checked(old('enforce_role_permissions', $settings['enforce_role_permissions']) === '1') aria-describedby="settings-enforce-roles-hint" class="mt-0.5 rounded border-slate-300 text-amber-600">
                    <span>
                        <span class="font-semibold">Enforce role permissions</span>
                        <span id="settings-enforce-roles-hint" class="block text-[11px] text-slate-500 mt-0.5">When on, each role only sees the modules listed for it under Approvals &amp; Audit, and deleting, cancelling or approving needs an admin or a role with approvals. When off, every role can do everything.</span>
                    </span>
                </label>
                @error('enforce_role_permissions')
                    <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="pt-4 border-t border-slate-100 flex justify-end">
                <button type="submit" class="btn bg-amber-600 hover:bg-amber-700 text-white font-semibold px-5 py-2 rounded-lg text-xs">
                    Save Business Profile & Settings
                </button>
            </div>
        </form>
    </div>
</div>
@endsection


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('header')@yield('header') · {{ $businessName }}@else{{ $businessName }} — Jewellery Shop Management @endif</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
@php
    // [route name, active pattern(s), label, icon, permission module(s) or null for everyone]
    $navSections = [
        'Overview' => [
            ['dashboard', 'dashboard', 'Dashboard & Analytics', 'chart', null],
            ['rates.index', 'rates.*', 'Metal Rates', 'coins', 'rates'],
        ],
        'Billing & Exchange' => [
            ['pos.index', 'pos.index', 'Jewellery POS', 'receipt', 'pos'],
            ['pos.invoices', ['pos.invoices', 'pos.invoice'], 'Invoices & Returns', 'return', 'pos'],
            ['old_gold.index', 'old_gold.*', 'Old Gold Exchange', 'scale', 'pos'],
        ],
        'Catalog & Vault' => [
            ['products.index', 'products.*', 'Product Master', 'ring', 'inventory'],
            ['inventory.index', 'inventory.index', 'Inventory & Stock', 'box', 'inventory'],
            ['inventory.labels', 'inventory.labels', 'Barcode & Tags', 'tag', 'inventory'],
            ['stones.hallmark', 'stones.hallmark', 'Diamonds & HUID', 'gem', 'inventory'],
        ],
        'Operations' => [
            ['crm.index', 'crm.*', 'CRM, Loyalty & Ads', 'users', 'customers'],
            ['schemes.index', 'schemes.*', 'Gold Savings Schemes', 'bank', 'schemes'],
            ['workshop.index', 'workshop.*', 'Karigar, Custom & Repair', 'tools', ['manufacturing', 'custom_orders', 'repairs']],
            ['purchases.index', 'purchases.*', 'Suppliers & Purchases', 'truck', 'purchases'],
        ],
        'Finance & Admin' => [
            ['finance.index', 'finance.*', 'Accounts & Finance', 'book', 'accounts'],
            ['admin.staff', 'admin.staff', 'Staff & Attendance', 'id-card', 'staff'],
            ['admin.branches', 'admin.branches', 'Multi-Branch', 'building', 'admin'],
            ['admin.security', 'admin.security', 'Approvals & Audit', 'shield', 'approvals'],
            ['admin.reports', 'admin.reports', 'BI Reports', 'trend', 'reports'],
            ['settings.index', 'settings.*', 'Showroom Settings', 'sliders', 'admin'],
        ],
    ];
@endphp
<body class="bg-slate-50 text-slate-800 antialiased"
      x-data="appShell"
      @keydown.escape.window="closeNav()">
<a href="#main" class="no-print sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 bg-white text-slate-900 px-4 py-2 rounded-lg shadow-pop text-sm font-medium">Skip to content</a>

<div class="min-h-screen lg:flex">
    <!-- Backdrop for the mobile drawer -->
    <div x-cloak x-show="navOpen" x-transition.opacity @click="closeNav()" class="no-print fixed inset-0 z-30 bg-slate-900/50 lg:hidden" aria-hidden="true"></div>

    <!-- Sidebar: static from lg, off-canvas drawer below -->
    <aside id="app-nav" x-ref="nav"
           :data-open="navOpen"
           aria-label="Main"
           class="no-print fixed inset-y-0 left-0 z-40 w-64 -translate-x-full data-[open=true]:translate-x-0 data-[open=true]:shadow-pop motion-safe:transition-transform duration-200 lg:static lg:translate-x-0 lg:shadow-none bg-slate-900 text-slate-200 shrink-0 flex flex-col border-r border-slate-800">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-amber-400 to-yellow-600 flex items-center justify-center text-slate-950 font-bold text-lg shadow" aria-hidden="true">✦</div>
            <div class="min-w-0">
                <div class="font-bold text-white tracking-tight truncate" title="{{ $businessName }}">{{ $businessName }}</div>
                <div class="text-[11px] text-amber-400/90 uppercase tracking-wider truncate" title="{{ $businessTagline }}">{{ $businessTagline }}</div>
            </div>
            <button type="button" x-ref="navClose" @click="closeNav()" aria-label="Close navigation"
                    class="lg:hidden ml-auto -mr-1.5 p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800">
                <x-icon name="close" class="w-5 h-5" />
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 text-sm">
            @foreach($navSections as $section => $links)
                @php
                    // Hide links the user's role can't open (only differs while role permissions are enforced).
                    $links = array_filter($links, fn ($link) => $link[4] === null || \Illuminate\Support\Facades\Gate::allows('module', (array) $link[4]));
                @endphp
                @continue($links === [])
                <div>
                    <div class="px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ $section }}</div>
                    @foreach($links as [$routeName, $pattern, $label, $icon])
                        @php $active = request()->routeIs(...(array) $pattern); @endphp
                        <a href="{{ route($routeName) }}"
                           @if($active) aria-current="page" @endif
                           class="btn flex items-center gap-2.5 px-3 py-2 rounded-lg {{ $active ? 'bg-amber-500/15 text-amber-300 font-medium' : 'text-slate-300 hover:bg-slate-800/70 hover:text-white' }}">
                            <x-icon :name="$icon" class="w-[18px] h-[18px]" />
                            <span>{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>

        <div class="p-4 border-t border-slate-800 text-xs text-slate-400">
            <div class="font-medium text-slate-200 truncate">{{ auth()->user()->name }}</div>
            <div class="capitalize">{{ auth()->user()->role }} · {{ auth()->user()->branch->code ?? 'HQ' }}</div>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col min-w-0" x-ref="main">
        <!-- Top Header -->
        <header class="no-print bg-white border-b border-slate-200 px-4 sm:px-6 py-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            <button type="button" x-ref="navToggle" @click="openNav()"
                    aria-controls="app-nav" aria-expanded="false" :aria-expanded="navOpen.toString()" aria-label="Open navigation"
                    class="lg:hidden -ml-1.5 p-1.5 rounded-lg text-slate-600 hover:bg-slate-100">
                <x-icon name="menu" class="w-6 h-6" />
            </button>

            <h1 class="flex-1 min-w-0 truncate text-base sm:text-lg font-semibold text-slate-800">@yield('header', 'Dashboard')</h1>

            <div class="flex items-center gap-2 sm:gap-4 text-xs">
                @can('module', 'pos')
                    <a href="{{ route('pos.index') }}" class="btn bg-amber-600 hover:bg-amber-700 text-white px-3 sm:px-3.5 py-1.5 rounded-lg font-medium whitespace-nowrap">+ New bill</a>
                @endcan
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="text-slate-500 hover:text-slate-800 font-medium px-2 py-1">Logout</button>
                </form>
            </div>

            {{-- $tickerRates comes from the Rates module (RatesServiceProvider); a rate of 0 shows as "Not set". --}}
            @if(! empty($tickerRates))
            {{-- Own row on phones, inline from md. --}}
            @php $canOpenRates = \Illuminate\Support\Facades\Gate::allows('module', 'rates'); @endphp
            <{{ $canOpenRates ? 'a' : 'div' }} @if($canOpenRates) href="{{ route('rates.index') }}" @endif title="Today's approved rates"
               class="order-last md:order-none basis-full md:basis-auto flex items-center justify-center gap-3 bg-amber-50 border border-amber-200/80 px-3 py-1.5 rounded-full text-xs text-amber-900 font-medium whitespace-nowrap overflow-x-auto {{ $canOpenRates ? 'hover:bg-amber-100' : '' }}">
                @foreach($tickerRates as $metal => $rate)
                    @unless($loop->first)<span class="text-amber-300" aria-hidden="true">|</span>@endunless
                    <span>{{ $metal }}: @if($rate > 0)@inr($rate, 0)/g @else Not set @endif</span>
                @endforeach
            </{{ $canOpenRates ? 'a' : 'div' }}>
            @endif
        </header>

        <!-- Alerts -->
        <div class="px-4 sm:px-6 pt-4 no-print">
            @foreach(['success' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'info' => 'bg-sky-50 border-sky-200 text-sky-800'] as $flashKey => $flashClasses)
                @if(session($flashKey))
                    <div x-data="{ open: true }" x-show="open" role="status" class="mb-3 border px-4 py-2.5 rounded-lg text-sm flex items-start justify-between gap-3 {{ $flashClasses }}">
                        <span>{{ session($flashKey) }}</span>
                        <button type="button" @click="open = false" class="shrink-0 opacity-70 hover:opacity-100 leading-none text-lg" aria-label="Dismiss message">&times;</button>
                    </div>
                @endif
            @endforeach
            @if($errors->any())
                <div role="alert" tabindex="-1" x-data x-init="$el.focus()" class="mb-3 bg-rose-50 border border-rose-200 text-rose-800 px-4 py-2.5 rounded-lg text-sm focus:outline-none">
                    <p class="font-medium">Please fix the following and try again:</p>
                    <ul class="list-disc list-inside mt-1">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <!-- Page Body -->
        <main id="main" tabindex="-1" class="flex-1 px-4 sm:px-6 pb-8 pt-2 focus:outline-none">
            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>

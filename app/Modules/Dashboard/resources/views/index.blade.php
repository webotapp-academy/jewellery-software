@extends('core::layouts.app')

@section('header', 'Executive Dashboard & Business Analytics')

@section('content')
<div class="space-y-6">
    <!-- Branch Filter -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex items-center gap-2">
            <select name="branch_id" data-autosubmit aria-label="Filter dashboard by branch" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                <option value="">All Branches (Consolidated)</option>
                @foreach($branches as $b)
                    <option value="{{ $b->id }}" {{ $branchId == $b->id ? 'selected' : '' }}>{{ $b->name }} ({{ $b->code }})</option>
                @endforeach
            </select>
        </form>
        <div class="flex items-center gap-2 text-xs">
            @if($pendingApprovals > 0)
                <a href="{{ route('admin.security') }}" class="bg-amber-100 text-amber-800 px-3 py-1.5 rounded-full font-medium">
                    {{ $pendingApprovals }} Pending Approvals
                </a>
            @endif
            @if($lowConsumables > 0)
                <a href="{{ route('inventory.index') }}" class="bg-rose-100 text-rose-800 px-3 py-1.5 rounded-full font-medium">
                    {{ $lowConsumables }} Low Consumables
                </a>
            @endif
        </div>
    </div>

    <!-- Primary KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">Total Sales Today</div>
            <div class="text-2xl font-bold text-slate-900 mt-1">@inr($todaySales, 0)</div>
            <div class="text-xs text-emerald-600 mt-1">Est. Profit: @inr($todayProfitEstimate, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">Current Stock Valuation</div>
            <div class="text-2xl font-bold text-amber-700 mt-1">@inr($stockValuation, 0)</div>
            <div class="text-xs text-slate-500 mt-1">{{ $availablePieces }} pieces in vault</div>
            @foreach($unpricedMetals as $unpricedMetal)
                <div class="text-xs text-rose-600 mt-1">{{ $unpricedMetal }} rate not set, so its metal is counted at ₹0</div>
            @endforeach
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">Metal Inventory Weight</div>
            <div class="text-xl font-bold text-slate-900 mt-1">{{ number_format($goldWeight, 2) }}g <span class="text-xs font-normal text-amber-600">Gold</span></div>
            <div class="text-xs text-slate-500 mt-1">{{ number_format($silverWeight, 1) }}g Silver · {{ number_format($diamondCarats, 2) }} ct Diamond</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
            <div class="text-xs font-medium text-slate-500">Receivables & Payables</div>
            <div class="text-xl font-bold text-rose-600 mt-1">@inr($outstandingCustomer, 0) <span class="text-xs font-normal text-slate-500">Due</span></div>
            <div class="text-xs text-slate-500 mt-1">Supplier Due: @inr($supplierOutstanding, 0)</div>
        </div>
    </div>

    <!-- Secondary KPIs -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="bg-white rounded-lg border border-slate-200 p-3">
            <div class="text-[11px] text-slate-500">Gold Sales</div>
            <div class="text-base font-bold text-slate-800">@inr($metalSales['Gold']->total ?? 0, 0)</div>
        </div>
        <div class="bg-white rounded-lg border border-slate-200 p-3">
            <div class="text-[11px] text-slate-500">Silver Sales</div>
            <div class="text-base font-bold text-slate-800">@inr($metalSales['Silver']->total ?? 0, 0)</div>
        </div>
        <div class="bg-white rounded-lg border border-slate-200 p-3">
            <div class="text-[11px] text-slate-500">Diamond Sales</div>
            <div class="text-base font-bold text-slate-800">@inr($diamondSales, 0)</div>
        </div>
        <div class="bg-white rounded-lg border border-slate-200 p-3">
            <div class="text-[11px] text-slate-500">Total Purchases</div>
            <div class="text-base font-bold text-slate-800">@inr($totalPurchaseValue, 0)</div>
        </div>
        <div class="bg-white rounded-lg border border-slate-200 p-3">
            <div class="text-[11px] text-slate-500">Old Gold Exchange</div>
            <div class="text-base font-bold text-slate-800">{{ $oldGoldCount }} (@inr($oldGoldValue, 0))</div>
        </div>
        <div class="bg-white rounded-lg border border-slate-200 p-3">
            <div class="text-[11px] text-slate-500">Pending Orders / Repairs</div>
            <div class="text-base font-bold text-slate-800">{{ $pendingOrders }} / {{ $pendingRepairs }}</div>
        </div>
    </div>

    <!-- Charts -->
    @php
        $salesPurchaseValues = [$totalSales, $totalPurchaseValue, $oldGoldValue, $stockValuation];
        $hasSalesPurchaseData = collect($salesPurchaseValues)->sum() > 0;
    @endphp
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">24K Gold Rate Movement (₹/g)</h2>
            @if($rateHistory->isNotEmpty())
                <div class="relative h-56">
                    <canvas id="rateChart" role="img" aria-label="24K gold rate per gram over the last {{ $rateHistory->count() }} updates"></canvas>
                </div>
            @else
                <p class="h-56 grid place-items-center text-sm text-slate-500">No approved 24K rates yet.</p>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">Sales vs Purchase Overview (₹)</h2>
            @if($hasSalesPurchaseData)
                <div class="relative h-56">
                    <canvas id="salesPurchaseChart" role="img" aria-label="Total sales, purchases, old gold exchange and stock valuation in rupees"></canvas>
                </div>
            @else
                <p class="h-56 grid place-items-center text-sm text-slate-500">No sales or purchases recorded yet.</p>
            @endif
        </div>
    </div>

    <!-- Branch & Staff Sales + Recent Invoices -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">Branch-wise Sales</h2>
            <div class="space-y-3">
                @forelse($branchSales as $b)
                    <div class="flex items-center justify-between text-sm border-b border-slate-100 pb-2">
                        <div>
                            <div class="font-medium text-slate-800">{{ $b->name }}</div>
                            <div class="text-xs text-slate-400">{{ $b->code }}</div>
                        </div>
                        <div class="font-semibold text-slate-900">@inr($b->total_sales ?? 0, 0)</div>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No branches yet.</p>
                @endforelse
            </div>
            <h2 class="text-sm font-semibold text-slate-800 mt-5 mb-3">Top Salespersons</h2>
            <div class="space-y-2">
                @forelse($staffSales as $s)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-slate-700">{{ $s->name }}</span>
                        <span class="font-semibold text-amber-700">@inr($s->total_sales ?? 0, 0)</span>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No staff sales yet.</p>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold text-slate-800">Recent Showroom Invoices</h2>
                <a href="{{ route('pos.invoices') }}" class="text-xs text-amber-700 font-medium hover:underline">View All →</a>
            </div>
            <div class="table-scroll">
                <table class="w-full text-sm">
                    <thead class="text-xs text-slate-500 uppercase bg-slate-50">
                        <tr>
                            <th class="px-3 py-2 text-left">Invoice #</th>
                            <th class="px-3 py-2 text-left">Customer</th>
                            <th class="px-3 py-2 text-left">Branch</th>
                            <th class="px-3 py-2 text-right">Amount</th>
                            <th class="px-3 py-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentInvoices as $inv)
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2 font-medium"><a href="{{ route('pos.invoice', $inv) }}" class="text-amber-700 hover:underline">{{ $inv->invoice_no }}</a></td>
                                <td class="px-3 py-2">{{ $inv->customer->name ?? 'Walk-in' }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ $inv->branch->code ?? '' }}</td>
                                <td class="px-3 py-2 text-right font-semibold">@inr($inv->grand_total, 2)</td>
                                <td class="px-3 py-2 text-center">
                                    <x-status-badge :status="$inv->status" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-4 text-center text-slate-400">No invoices yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const inr = (value) => '₹' + Number(value).toLocaleString('en-IN', { maximumFractionDigits: 0 });
    const baseOptions = {
        maintainAspectRatio: false,
        animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: (item) => inr(item.parsed.y) } } },
        scales: { y: { ticks: { callback: inr } } },
    };

    const rateCtx = document.getElementById('rateChart');
    if (rateCtx && window.Chart) {
        new window.Chart(rateCtx, {
            type: 'line',
            data: {
                labels: @json($rateHistory->map(fn($r) => $r->effective_at->format('d M'))),
                datasets: [{
                    label: '24K Gold (₹/g)',
                    data: @json($rateHistory->pluck('rate_per_gram')),
                    borderColor: '#d97706',
                    backgroundColor: 'rgba(217, 119, 6, 0.1)',
                    fill: true,
                    tension: 0.35
                }]
            },
            options: baseOptions
        });
    }

    const spCtx = document.getElementById('salesPurchaseChart');
    if (spCtx && window.Chart) {
        new window.Chart(spCtx, {
            type: 'bar',
            data: {
                labels: ['Total Sales', 'Total Purchases', 'Old Gold Exchange', 'Stock Valuation'],
                datasets: [{
                    label: 'Value (₹)',
                    data: @json($salesPurchaseValues),
                    backgroundColor: ['#059669', '#2563eb', '#d97706', '#0f172a'],
                    borderRadius: 6
                }]
            },
            // Bar lengths must start at zero or small values look smaller than they are.
            options: { ...baseOptions, scales: { y: { beginAtZero: true, ticks: { callback: inr } } } }
        });
    }
});
</script>
@endpush


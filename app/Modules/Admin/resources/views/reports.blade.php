@extends('core::layouts.app')

@section('header', 'Business Intelligence & Comprehensive Reports')

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Daily Sales</div>
            <div class="text-xl font-bold text-slate-900 mt-1">@inr($dailySales, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Monthly Sales</div>
            <div class="text-xl font-bold text-emerald-700 mt-1">@inr($monthlySales, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Old Gold Exchange Total</div>
            <div class="text-xl font-bold text-amber-700 mt-1">@inr($oldGoldTotal, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Supplier Purchases</div>
            <div class="text-xl font-bold text-slate-900 mt-1">@inr($purchaseTotal, 0)</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Purity-wise Sales Report</h2>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-3 py-2 text-left">Purity</th><th class="px-3 py-2 text-right">Net Weight</th><th class="px-3 py-2 text-right">Sales Value</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($puritySales as $ps)
                            <tr><td class="px-3 py-2 font-bold">{{ $ps->purity }}</td><td class="px-3 py-2 text-right">{{ number_format($ps->weight, 3) }}g</td><td class="px-3 py-2 text-right font-semibold">@inr($ps->total, 2)</td></tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-sm text-slate-500">No sales yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Weight-wise Stock Report</h2>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-3 py-2 text-left">Metal & Purity</th><th class="px-3 py-2 text-right">Pieces</th><th class="px-3 py-2 text-right">Net Weight</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($metalStock as $ms)
                            <tr><td class="px-3 py-2 font-bold">{{ $ms->metal_type }} {{ $ms->purity }}</td><td class="px-3 py-2 text-right">{{ $ms->pieces }}</td><td class="px-3 py-2 text-right font-semibold text-amber-700">{{ number_format($ms->net_weight, 3) }}g</td></tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-sm text-slate-500">No stock in the vault.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Branch Performance Comparison</h2>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-3 py-2 text-left">Branch</th><th class="px-3 py-2 text-right">Making Revenue</th><th class="px-3 py-2 text-right">Total Sales</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($branchComparison as $bc)
                            <tr><td class="px-3 py-2 font-bold">{{ $bc->name }}</td><td class="px-3 py-2 text-right">@inr($bc->making_revenue ?? 0, 2)</td><td class="px-3 py-2 text-right font-semibold">@inr($bc->sales ?? 0, 2)</td></tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-sm text-slate-500">No branches yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Staff Sales Performance</h2>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-3 py-2 text-left">Staff</th><th class="px-3 py-2 text-right">Bills</th><th class="px-3 py-2 text-right">Total Sales</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($staffPerformance as $sp)
                            <tr><td class="px-3 py-2 font-bold">{{ $sp->name }}</td><td class="px-3 py-2 text-right">{{ $sp->invoice_count }}</td><td class="px-3 py-2 text-right font-semibold text-emerald-700">@inr($sp->total_sales ?? 0, 2)</td></tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-sm text-slate-500">No staff sales yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection


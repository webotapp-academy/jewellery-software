@extends('core::layouts.app')

@section('header', 'Old Gold Exchange & Purchase')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 h-fit" x-data="oldGoldValuation(@js((float) $rate24k))">
        <h2 class="text-base font-semibold text-slate-800 mb-3">Old Gold Valuation & Registration</h2>
        <form action="{{ route('old_gold.store') }}" method="POST" class="space-y-2.5 text-xs">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <x-select id="old-gold-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2.5 py-2">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="old-gold-customer" label="Customer" name="customer_id" class="border border-slate-300 rounded-lg px-2.5 py-2">
                    <option value="">Walk-in Customer</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </x-select>
            </div>
            <x-input id="old-gold-description" label="Item description" name="item_description" required placeholder="e.g. Old 22K bangles" class="w-full border border-slate-300 rounded-lg px-3 py-2" />
            <div class="grid grid-cols-2 gap-2">
                <x-input id="old-gold-gross" label="Gross wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="gross_weight" x-model.number="gross" required class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5" />
                <x-input id="old-gold-stone" label="Stone wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="stone_weight" x-model.number="stone" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5" />
            </div>
            <div class="grid grid-cols-3 gap-2">
                <x-input id="old-gold-tested-purity" label="Tested purity" name="tested_purity" value="22K" required class="w-full border border-slate-300 rounded-lg px-2 py-1.5" />
                <x-input id="old-gold-purity-pct" label="Purity %" type="number" min="0" step="0.01" inputmode="decimal" name="purity_pct" x-model.number="purityPct" required class="w-full border border-slate-300 rounded-lg px-2 py-1.5" />
                <x-input id="old-gold-rate" label="24K rate ₹/g" type="number" min="0" step="0.01" inputmode="decimal" name="applied_rate" x-model.number="rate" class="w-full border border-slate-300 rounded-lg px-2 py-1.5" />
            </div>
            <p class="text-[11px] text-slate-500">The 24K rate starts at today's approved rate. Leave it blank to use that rate; a typed rate must be within 20% of it.</p>
            <div class="grid grid-cols-3 gap-2">
                <x-input id="old-gold-deduction" label="Deduction %" type="number" min="0" step="0.1" inputmode="decimal" name="deduction_pct" x-model.number="deduction" class="w-full border border-slate-300 rounded-lg px-2 py-1.5" />
                <x-input id="old-gold-melting-loss" label="Melting loss %" type="number" min="0" step="0.1" inputmode="decimal" name="melting_loss_pct" x-model.number="meltingLoss" class="w-full border border-slate-300 rounded-lg px-2 py-1.5" />
                <x-select id="old-gold-settlement" label="Settlement" name="settlement_type" class="w-full border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="exchange">Exchange</option>
                    <option value="cash">Cash</option>
                    <option value="bank">Bank</option>
                </x-select>
            </div>

            <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 space-y-1">
                <div class="flex justify-between"><span>Net weight</span><span class="font-semibold tabular-nums" x-text="result.net_weight.toFixed(3) + ' g'"></span></div>
                <div class="flex justify-between"><span>Fine gold weight</span><span class="font-semibold tabular-nums" x-text="result.fine_gold_weight.toFixed(3) + ' g'"></span></div>
                <div class="flex justify-between"><span>After deduction & melting loss</span><span class="font-semibold tabular-nums" x-text="result.effective_weight.toFixed(3) + ' g'"></span></div>
                <div class="flex justify-between text-sm font-bold text-amber-800 border-t border-amber-200 pt-1">
                    <span>Estimated valuation</span>
                    <span class="tabular-nums" x-text="inr(result.valuation_amount)"></span>
                </div>
            </div>

            <label class="flex items-center gap-2 text-slate-600">
                <input type="checkbox" name="customer_declaration" value="1" checked required>
                Customer ownership consent & KYC declaration obtained
            </label>
            <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 rounded-lg">Generate Old Gold Receipt</button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5">
        <h2 class="text-base font-semibold text-slate-800 mb-4">Old Gold Receipts & Refinery Transfers</h2>
        <div class="table-scroll">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-3 py-2 text-left">Receipt #</th>
                        <th class="px-3 py-2 text-left">Customer & Item</th>
                        <th class="px-3 py-2 text-right">Net / Fine Wt</th>
                        <th class="px-3 py-2 text-right">Valuation</th>
                        <th class="px-3 py-2 text-center">Status</th>
                        <th class="px-3 py-2 text-right">Refinery</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($purchases as $p)
                        <tr>
                            <td class="px-3 py-2 font-bold">{{ $p->receipt_no }}</td>
                            <td class="px-3 py-2">
                                <div class="font-medium">{{ $p->customer->name ?? 'Walk-in' }}</div>
                                <div class="text-slate-500">{{ $p->item_description }} ({{ $p->tested_purity }})</div>
                            </td>
                            <td class="px-3 py-2 text-right">{{ number_format($p->net_weight, 3) }}g / <span class="text-amber-700 font-semibold">{{ number_format($p->fine_gold_weight, 3) }}g</span></td>
                            <td class="px-3 py-2 text-right font-bold">@inr($p->valuation_amount, 2)</td>
                            <td class="px-3 py-2 text-center"><x-status-badge :status="$p->status" /></td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @if($p->refinery_name)
                                    <span class="text-emerald-700 font-medium">{{ $p->refinery_name }}</span>
                                @elseif($p->invoice_id)
                                    <span class="text-slate-500">Adjusted on invoice</span>
                                @endif
                                @can('manage', 'pos')
                                    @if($p->canGoToRefinery())
                                        <form action="{{ route('old_gold.refinery', $p) }}" method="POST" class="inline-flex gap-1" data-confirm="Send {{ $p->receipt_no }} to the refinery? This can't be undone.">
                                            @csrf
                                            <input type="text" name="refinery_name" value="MMTC-PAMP" required maxlength="255" aria-label="Refinery for {{ $p->receipt_no }}" class="border rounded px-1.5 py-0.5 w-24 text-[11px]">
                                            <button type="submit" class="btn bg-slate-800 hover:bg-slate-900 text-white px-2 py-0.5 rounded text-[11px]">Send</button>
                                        </form>
                                    @endif
                                    @if($p->isDeletable())
                                        <form action="{{ route('old_gold.destroy', $p) }}" method="POST" class="inline" data-confirm="Delete old gold purchase {{ $p->receipt_no }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] text-rose-600 hover:underline ml-1.5">Delete</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-500">No old gold receipts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $purchases->links() }}</div>
    </div>
</div>
@endsection


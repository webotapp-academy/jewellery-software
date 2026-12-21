@extends('core::layouts.app')

@section('header', 'Accounts, Finance, Vouchers & GST Reports')

@section('content')
<div class="space-y-6">
    <!-- Financial Summary -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Total Sales Revenue</div>
            <div class="text-xl font-bold text-emerald-700 mt-1">@inr($totalSales, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Making Charge Income</div>
            <div class="text-xl font-bold text-amber-700 mt-1">@inr($totalMakingRevenue, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Total Purchases & Expenses</div>
            <div class="text-xl font-bold text-slate-900 mt-1">@inr($totalPurchases + $totalExpenses, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Output GST (CGST+SGST+IGST)</div>
            <div class="text-xl font-bold text-slate-900 mt-1">@inr($totalCgst + $totalSgst + $totalIgst, 0)</div>
            <div class="text-[11px] text-slate-400">Input GST: @inr($inputGst, 0)</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Receivables / Payables</div>
            <div class="text-sm font-bold text-slate-800 mt-1">Rec: @inr($netReceivables, 0)</div>
            <div class="text-xs text-rose-600 font-semibold">Pay: @inr($netPayables, 0)</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Post Voucher & Expense -->
        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="text-sm font-semibold text-slate-800 mb-3">Post Payment / Receipt / Contra / Journal Voucher</h2>
                <form action="{{ route('finance.vouchers.store') }}" method="POST" class="space-y-2.5 text-xs" x-data="{ voucherType: @js(old('_form') === 'finance.vouchers.store' ? old('type', array_key_first($voucherTypes)) : array_key_first($voucherTypes)) }">
                    @csrf
                    <input type="hidden" name="_form" value="finance.vouchers.store">
                    <div class="grid grid-cols-2 gap-2">
                        <x-select scope="finance.vouchers.store" id="voucher-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</x-select>
                        <x-select scope="finance.vouchers.store" id="voucher-type" label="Voucher type" name="type" x-model="voucherType" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($voucherTypes as $value => $typeLabel)<option value="{{ $value }}">{{ $typeLabel }}</option>@endforeach</x-select>
                    </div>
                    <x-select scope="finance.vouchers.store" id="voucher-account" label="Account" name="account_id" class="border border-slate-300 rounded-lg px-3 py-2">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>@endforeach</x-select>
                    <div x-show="voucherType === 'contra'" x-cloak>
                        <x-select scope="finance.vouchers.store" id="voucher-contra-account" label="Move to account" name="contra_account_id" x-bind:disabled="voucherType !== 'contra'" class="border border-slate-300 rounded-lg px-3 py-2"><option value="">None</option>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>@endforeach</x-select>
                    </div>
                    <p class="text-[11px] text-slate-500">Receipt adds to the account, payment takes from it, contra moves the amount to the second account, journal is a record only.</p>
                    <div class="grid grid-cols-2 gap-2">
                        <x-input scope="finance.vouchers.store" id="voucher-amount" label="Amount ₹" type="number" min="0" step="0.01" inputmode="decimal" name="amount" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                        <x-input scope="finance.vouchers.store" id="voucher-date" label="Date" type="date" name="voucher_date" value="{{ date('Y-m-d') }}" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    </div>
                    <x-input scope="finance.vouchers.store" id="voucher-narration" label="Narration" type="text" name="narration" required class="border border-slate-300 rounded-lg px-3 py-2" />
                    <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-700 text-white font-semibold py-2 rounded-lg">Post Voucher</button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="text-sm font-semibold text-slate-800 mb-3">Record Showroom Expense</h2>
                <form action="{{ route('finance.expenses.store') }}" method="POST" class="space-y-2.5 text-xs">
                    @csrf
                    <input type="hidden" name="_form" value="finance.expenses.store">
                    <x-select scope="finance.expenses.store" id="expense-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-3 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</x-select>
                    <x-input scope="finance.expenses.store" id="expense-category" label="Category" type="text" name="category" required placeholder="e.g. Rent, Security, Tea" class="border border-slate-300 rounded-lg px-3 py-2" />
                    <div class="grid grid-cols-3 gap-2">
                        <x-input scope="finance.expenses.store" id="expense-amount" label="Amount ₹" type="number" min="0" step="0.01" inputmode="decimal" name="amount" required class="border border-slate-300 rounded-lg px-2 py-2" />
                        <x-input scope="finance.expenses.store" id="expense-date" label="Date" type="date" name="expense_date" value="{{ date('Y-m-d') }}" required class="border border-slate-300 rounded-lg px-2 py-2" />
                        <x-select scope="finance.expenses.store" id="expense-paid-via" label="Paid via" name="paid_via" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($paidViaOptions as $value => $paidViaLabel)<option value="{{ $value }}">{{ $paidViaLabel }}</option>@endforeach</x-select>
                    </div>
                    <x-input scope="finance.expenses.store" id="expense-description" label="Description" type="text" name="description" required class="border border-slate-300 rounded-lg px-3 py-2" />
                    <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 rounded-lg">Save Expense</button>
                </form>
            </div>
        </div>

        <!-- Chart of Accounts & Vouchers -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="text-base font-semibold text-slate-800 mb-3">Cashbook, Bankbook & Trial Balance Accounts</h2>
                <div class="table-scroll">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-3 py-2 text-left">Code</th><th class="px-3 py-2 text-left">Account Name</th><th class="px-3 py-2 text-left">Type</th><th class="px-3 py-2 text-right">Balance</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($accounts as $acc)
                                <tr>
                                    <td class="px-3 py-2 font-mono">{{ $acc->code }}</td>
                                    <td class="px-3 py-2 font-semibold">{{ $acc->name }}</td>
                                    <td class="px-3 py-2 uppercase text-slate-500">{{ $acc->type }}</td>
                                    <td class="px-3 py-2 text-right font-bold">@inr($acc->balance, 2)</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-6 text-center text-sm text-slate-500">No accounts yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="text-base font-semibold text-slate-800 mb-3">Recent Financial Vouchers</h2>
                <div class="table-scroll">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-2 py-2 text-left">Voucher #</th><th class="px-2 py-2 text-left">Type</th><th class="px-2 py-2 text-left">Narration</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-right">Action</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($vouchers as $v)
                                <tr>
                                    <td class="px-2 py-2 font-bold">{{ $v->voucher_no }}</td>
                                    <td class="px-2 py-2 uppercase">{{ $v->type }}</td>
                                    <td class="px-2 py-2">
                                        {{ $v->narration }}
                                        <span class="block text-[11px] text-slate-500">{{ $v->account->name ?? '' }}@if($v->type === 'contra' && $v->contraAccount) &rarr; {{ $v->contraAccount->name }}@endif</span>
                                    </td>
                                    <td class="px-2 py-2 text-right font-semibold">@inr($v->amount, 2)</td>
                                    <td class="px-2 py-2 text-right whitespace-nowrap">
                                        @can('manage', 'accounts')
                                            <form action="{{ route('finance.vouchers.destroy', $v) }}" method="POST" class="inline" data-confirm="{{ $v->balance_applied ? "Delete voucher {$v->voucher_no} and reverse its balance change?" : "Delete voucher {$v->voucher_no}? It changed no balances." }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:underline">Delete</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-500">No vouchers yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <h3 class="text-sm font-semibold text-slate-800 mt-6 mb-2">Recent Recorded Expenses</h3>
                <div class="table-scroll">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase"><tr><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-left">Category</th><th class="px-2 py-2 text-left">Description</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-right">Action</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($expenses as $e)
                                <tr>
                                    <td class="px-2 py-2 text-slate-500">{{ $e->expense_date->format('d M Y') }}</td>
                                    <td class="px-2 py-2 font-medium">{{ $e->category }} ({{ $e->paid_via }})</td>
                                    <td class="px-2 py-2">{{ $e->description }}</td>
                                    <td class="px-2 py-2 text-right font-semibold text-rose-600">@inr($e->amount, 2)</td>
                                    <td class="px-2 py-2 text-right whitespace-nowrap">
                                        @can('manage', 'accounts')
                                            <form action="{{ route('finance.expenses.destroy', $e) }}" method="POST" class="inline" data-confirm="Delete expense {{ $e->category }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:underline">Delete</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-500">No expenses recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection


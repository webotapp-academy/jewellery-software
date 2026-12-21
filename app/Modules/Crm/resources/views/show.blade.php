@extends('core::layouts.app')

@section('header', 'Customer Profile — ' . $customer->name)

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <div>
            <div class="text-xs text-slate-400">{{ $customer->customer_code }}</div>
            <h2 class="text-lg font-bold text-slate-900">{{ $customer->name }}</h2>
            <div class="text-xs text-slate-600 mt-1">{{ $customer->phone }} · {{ $customer->email }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ $customer->address }}</div>
            <div class="mt-2 inline-block px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-bold uppercase">{{ $customer->group_tier }} Member</div>
        </div>

        <div class="border-t border-slate-100 pt-3 text-xs space-y-1">
            <div><span class="text-slate-500">PAN:</span> {{ $customer->pan_number ?? '-' }}</div>
            <div><span class="text-slate-500">DOB:</span> {{ $customer->dob?->format('d M Y') ?? '-' }}</div>
            <div><span class="text-slate-500">Anniversary:</span> {{ $customer->anniversary?->format('d M Y') ?? '-' }}</div>
            <div><span class="text-slate-500">Loyalty Points:</span> <strong class="text-emerald-700">{{ $customer->loyalty_points }}</strong></div>
            <div><span class="text-slate-500">Outstanding:</span> <strong class="text-rose-600">@inr($customer->outstanding_balance, 2)</strong></div>
        </div>

        <form action="{{ route('crm.loyalty', $customer) }}" method="POST" class="border-t border-slate-100 pt-3 space-y-2 text-xs">
            @csrf
            <div class="font-semibold text-slate-700">Adjust / Redeem Loyalty Points</div>
            <div class="grid grid-cols-2 gap-2">
                <x-select id="loyalty-type" label="Action" name="type" class="border border-slate-300 rounded-lg px-2 py-1.5">
                    <option value="earn">Add Points</option>
                    <option value="redeem">Redeem Points</option>
                    <option value="adjust">Correct balance (+/-)</option>
                </x-select>
                <x-input id="loyalty-points" label="Points" type="number" name="points" step="1" required hint="Positive to add or redeem; a correction can be negative, e.g. -50." class="border border-slate-300 rounded-lg px-2 py-1.5" />
            </div>
            <x-input id="loyalty-description" label="Reason / reference" name="description" required class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5" />
            <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-700 text-white py-1.5 rounded-lg font-semibold">Update Points</button>
        </form>
    </div>

    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Purchase History</h3>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr><th class="px-2 py-2 text-left">Invoice</th><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-right">Amount</th><th class="px-2 py-2 text-center">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($customer->invoices as $inv)
                            <tr>
                                <td class="px-2 py-2 font-medium"><a href="{{ route('pos.invoice', $inv) }}" class="text-amber-700 hover:underline">{{ $inv->invoice_no }}</a></td>
                                <td class="px-2 py-2">{{ $inv->billed_at->format('d M Y') }}</td>
                                <td class="px-2 py-2 text-right font-semibold">@inr($inv->grand_total, 2)</td>
                                <td class="px-2 py-2 text-center"><x-status-badge :status="$inv->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-sm text-slate-500">No purchases yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Loyalty Ledger</h3>
            <div class="space-y-1.5 text-xs">
                @forelse($customer->loyaltyTransactions as $lt)
                    <div class="flex justify-between border-b border-slate-100 pb-1">
                        <span>{{ $lt->description }} ({{ ucfirst($lt->type) }})</span>
                        @php $signedPoints = $lt->signedPoints(); @endphp
                        <span class="font-semibold {{ $signedPoints < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $signedPoints < 0 ? '-' : '+' }}{{ abs($signedPoints) }}</span>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No loyalty activity yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection


@extends('core::layouts.app')

@section('header', 'Purchases & Supplier Management')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Record Purchase Invoice</h2>
            <form action="{{ route('purchases.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <x-select id="purchase-supplier" label="Supplier" name="supplier_id" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($suppliers->where('is_active', true) as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </x-select>
                <div class="grid grid-cols-2 gap-2">
                    <x-select id="purchase-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2 py-2">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </x-select>
                    <x-input id="purchase-bill-date" label="Bill date" type="date" name="bill_date" value="{{ date('Y-m-d') }}" required class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-select id="purchase-metal" label="Metal" name="metal_type" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($metals as $metal)<option value="{{ $metal }}">{{ $metal }}</option>@endforeach</x-select>
                    <x-input id="purchase-purity" label="Purity" name="purity" value="22K" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input id="purchase-weight" label="Weight (g)" type="number" min="0" step="0.001" inputmode="decimal" name="metal_weight" required class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-input id="purchase-total" label="Total bill ₹" type="number" min="0" step="0.01" inputmode="decimal" name="total_amount" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="purchase-paid" label="Paid now ₹" type="number" min="0" step="0.01" inputmode="decimal" name="paid_amount" value="0" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-select id="purchase-payment-method" label="Paid via" name="payment_method" class="border border-slate-300 rounded-lg px-2 py-2">
                        @foreach($paymentMethods as $value => $methodLabel)
                            <option value="{{ $value }}">{{ $methodLabel }}</option>
                        @endforeach
                    </x-select>
                    <x-input id="purchase-payment-reference" label="Payment ref." name="payment_reference" maxlength="80" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 rounded-lg">Save Purchase Bill</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Add New Supplier</h2>
            <form action="{{ route('suppliers.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <x-input id="supplier-name" label="Supplier name" name="name" required class="w-full border border-slate-300 rounded-lg px-3 py-2" />
                <div class="grid grid-cols-2 gap-2">
                    <x-input id="supplier-phone" label="Phone" type="tel" name="phone" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="supplier-gstin" label="GSTIN" name="gstin" maxlength="15" placeholder="27AAACG1234F1Z2" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <x-select id="supplier-category" label="Category" name="category" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($supplierCategories as $value => $categoryLabel)
                        <option value="{{ $value }}">{{ $categoryLabel }}</option>
                    @endforeach
                </x-select>
                <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-700 text-white font-semibold py-2 rounded-lg">Register Supplier</button>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Purchase Bills & Supplier Payments</h2>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr><th class="px-2 py-2 text-left">Bill #</th><th class="px-2 py-2 text-left">Supplier</th><th class="px-2 py-2 text-right">Weight</th><th class="px-2 py-2 text-right">Total</th><th class="px-2 py-2 text-right">Due</th><th class="px-2 py-2 text-right">Actions</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($purchaseInvoices as $pi)
                            @php $due = $pi->amountDue(); @endphp
                            <tr>
                                <td class="px-2 py-2 font-bold">{{ $pi->bill_no }}</td>
                                <td class="px-2 py-2">{{ $pi->supplier->name ?? '' }}</td>
                                <td class="px-2 py-2 text-right">{{ number_format($pi->metal_weight, 2) }}g</td>
                                <td class="px-2 py-2 text-right font-semibold">@inr($pi->total_amount, 0)</td>
                                <td class="px-2 py-2 text-right text-rose-600 font-semibold">@inr($due, 0)</td>
                                <td class="px-2 py-2 text-right whitespace-nowrap">
                                    @if(in_array($pi->status, \App\Modules\Purchases\Models\PurchaseInvoice::CLOSED_STATUSES, true))
                                        <span class="text-slate-500 font-semibold text-[11px] capitalize">{{ $pi->status }}</span>
                                    @elseif($due > 0)
                                        <form action="{{ route('suppliers.pay') }}" method="POST" class="inline-flex gap-1" data-confirm="Record a payment of {amount} to {{ $pi->supplier->name ?? 'the supplier' }} for bill {{ $pi->bill_no }}?">
                                            @csrf
                                            <input type="hidden" name="purchase_invoice_id" value="{{ $pi->id }}">
                                            <input type="hidden" name="payment_date" value="{{ date('Y-m-d') }}">
                                            <select name="method" aria-label="Payment method for {{ $pi->bill_no }}" class="border rounded px-1 py-0.5 text-[11px]">
                                                @foreach($paymentMethods as $value => $methodLabel)
                                                    <option value="{{ $value }}">{{ $methodLabel }}</option>
                                                @endforeach
                                            </select>
                                            <input type="number" min="0.01" max="{{ $due }}" step="0.01" inputmode="decimal" name="amount" value="{{ $due }}" aria-label="Payment amount for {{ $pi->bill_no }}" class="border rounded px-1.5 py-0.5 w-16 text-[11px]">
                                            <button type="submit" class="btn bg-emerald-600 hover:bg-emerald-700 text-white px-2 py-0.5 rounded text-[11px]">Pay</button>
                                        </form>
                                    @else
                                        <span class="text-emerald-700 font-semibold text-[11px]">Paid</span>
                                    @endif
                                    @can('manage', 'purchases')
                                        <form action="{{ route('purchases.destroy', $pi) }}" method="POST" class="inline" data-confirm="Delete purchase bill {{ $pi->bill_no }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] text-rose-600 hover:underline ml-1.5">Delete</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-500">No purchase bills yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Supplier Ledger Summary</h3>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr><th class="px-2 py-2 text-left">Supplier</th><th class="px-2 py-2 text-left">Category / GSTIN</th><th class="px-2 py-2 text-right">Total Billed</th><th class="px-2 py-2 text-right">Outstanding</th><th class="px-2 py-2 text-right">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($suppliers as $s)
                            <tr>
                                <td class="px-2 py-2 font-semibold">{{ $s->name }}</td>
                                <td class="px-2 py-2">{{ $s->category }} · {{ $s->gstin }}</td>
                                <td class="px-2 py-2 text-right">@inr($s->purchase_invoices_sum_total_amount ?? 0, 0)</td>
                                <td class="px-2 py-2 text-right text-rose-600 font-semibold">@inr(($s->purchase_invoices_sum_total_amount ?? 0) - ($s->purchase_invoices_sum_paid_amount ?? 0), 0)</td>
                                <td class="px-2 py-2 text-right whitespace-nowrap">
                                    @can('manage', 'purchases')
                                        <form action="{{ route('suppliers.destroy', $s) }}" method="POST" class="inline" data-confirm="Delete supplier {{ $s->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] text-rose-600 hover:underline">Delete</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-500">No suppliers yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection


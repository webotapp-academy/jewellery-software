@extends('core::layouts.app')

@section('header', 'Karigar Manufacturing, Custom Orders & Jewellery Repairs')

@section('content')
<div class="space-y-6">
    <!-- 3 Creation Forms -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Manufacturing Job -->
        @can('module', 'manufacturing')
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">New Karigar Manufacturing Job</h2>
            <form action="{{ route('workshop.mfg.store') }}" method="POST" class="space-y-2 text-xs">
                @csrf
                <input type="hidden" name="_form" value="workshop.mfg.store">
                <div class="grid grid-cols-2 gap-2">
                    <x-select scope="workshop.mfg.store" id="mfg-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</x-select>
                    <x-select scope="workshop.mfg.store" id="mfg-artisan" label="Artisan" name="artisan_id" class="border border-slate-300 rounded-lg px-2 py-2">
                        <option value="">Not assigned</option>
                        @foreach($artisans as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                    </x-select>
                </div>
                <x-input scope="workshop.mfg.store" id="mfg-design" label="Design name" type="text" name="design_name" required class="border border-slate-300 rounded-lg px-3 py-2" />
                <div class="grid grid-cols-3 gap-2">
                    <x-select scope="workshop.mfg.store" id="mfg-metal" label="Metal" name="metal_type" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($metals as $metal)<option @selected(old('_form') === 'workshop.mfg.store' && old('metal_type') === $metal)>{{ $metal }}</option>@endforeach</x-select>
                    <x-select scope="workshop.mfg.store" id="mfg-purity" label="Purity" name="purity" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($purities as $purity)<option @selected((old('_form') === 'workshop.mfg.store' ? old('purity') : '22K') === $purity)>{{ $purity }}</option>@endforeach</x-select>
                    <x-input scope="workshop.mfg.store" id="mfg-weight" label="Issue wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="issued_weight" required class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input scope="workshop.mfg.store" id="mfg-expected-weight" label="Expected wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="expected_weight" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="workshop.mfg.store" id="mfg-labour" label="Labour ₹" type="number" min="0" step="0.01" inputmode="decimal" name="labour_charge" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="workshop.mfg.store" id="mfg-expected" label="Expected date" type="date" name="expected_date" class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white py-2 rounded-lg font-semibold">Issue Metal & Start Job</button>
            </form>
        </div>
        @endcan

        <!-- Custom Order -->
        @can('module', 'custom_orders')
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">New Custom Jewellery Order</h2>
            <form action="{{ route('workshop.custom.store') }}" method="POST" class="space-y-2 text-xs">
                @csrf
                <input type="hidden" name="_form" value="workshop.custom.store">
                <div class="grid grid-cols-2 gap-2">
                    <x-select scope="workshop.custom.store" id="custom-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</x-select>
                    <x-select scope="workshop.custom.store" id="custom-customer" label="Customer" name="customer_id" required class="border border-slate-300 rounded-lg px-2 py-2">@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</x-select>
                </div>
                <x-input scope="workshop.custom.store" id="custom-title" label="Design title" type="text" name="title" required class="border border-slate-300 rounded-lg px-3 py-2" />
                <div class="grid grid-cols-3 gap-2">
                    <x-select scope="workshop.custom.store" id="custom-metal" label="Metal" name="metal_type" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($metals as $metal)<option @selected(old('_form') === 'workshop.custom.store' && old('metal_type') === $metal)>{{ $metal }}</option>@endforeach</x-select>
                    <x-select scope="workshop.custom.store" id="custom-purity" label="Purity" name="purity" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($purities as $purity)<option @selected((old('_form') === 'workshop.custom.store' ? old('purity') : '22K') === $purity)>{{ $purity }}</option>@endforeach</x-select>
                    <x-input scope="workshop.custom.store" id="custom-weight" label="Est. wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="estimated_weight" required class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input scope="workshop.custom.store" id="custom-rate" label="Locked rate ₹/g" type="number" min="0" step="0.01" inputmode="decimal" name="locked_rate" value="{{ $rate22k }}" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="workshop.custom.store" id="custom-amount" label="Est. amount ₹" type="number" min="0" step="0.01" inputmode="decimal" name="estimated_amount" required class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="workshop.custom.store" id="custom-advance" label="Advance ₹" type="number" min="0" step="0.01" inputmode="decimal" name="advance_paid" value="0" hint="Up to the estimated amount" class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-700 text-white py-2 rounded-lg font-semibold">Create Custom Order</button>
            </form>
        </div>
        @endcan

        <!-- Repair Job -->
        @can('module', 'repairs')
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-sm font-semibold text-slate-800 mb-3">Register Jewellery Repair</h2>
            <form action="{{ route('workshop.repair.store') }}" method="POST" class="space-y-2 text-xs">
                @csrf
                <input type="hidden" name="_form" value="workshop.repair.store">
                <div class="grid grid-cols-2 gap-2">
                    <x-select scope="workshop.repair.store" id="repair-branch" label="Branch" name="branch_id" class="border border-slate-300 rounded-lg px-2 py-2">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</x-select>
                    <x-select scope="workshop.repair.store" id="repair-customer" label="Customer" name="customer_id" required class="border border-slate-300 rounded-lg px-2 py-2">@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</x-select>
                </div>
                <x-input scope="workshop.repair.store" id="repair-description" label="Item & repair description" type="text" name="item_description" required placeholder="e.g. Gold chain, broken clasp" class="border border-slate-300 rounded-lg px-3 py-2" />
                <div class="grid grid-cols-3 gap-2">
                    <x-input scope="workshop.repair.store" id="repair-weight" label="Recv. wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="receiving_weight" required class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="workshop.repair.store" id="repair-charges" label="Charges ₹" type="number" min="0" step="0.01" inputmode="decimal" name="repair_charges" required class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="workshop.repair.store" id="repair-delivery" label="Delivery date" type="date" name="expected_delivery" class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <x-select scope="workshop.repair.store" id="repair-artisan" label="Artisan" name="artisan_id" class="border border-slate-300 rounded-lg px-3 py-2">
                    <option value="">Not assigned</option>
                    @foreach($artisans as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </x-select>
                <button type="submit" class="btn w-full bg-slate-800 hover:bg-slate-900 text-white py-2 rounded-lg font-semibold">Log Repair Job</button>
            </form>
        </div>
        @endcan
    </div>

    <!-- Lists -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Manufacturing Job Work</h3>
            <div class="space-y-3 text-xs">
                @forelse($manufacturingOrders as $m)
                    <div class="border border-slate-200 rounded-lg p-3">
                        <div class="flex justify-between font-bold"><span>{{ $m->job_no }}</span><x-status-badge :status="$m->stage" /></div>
                        <div class="font-medium mt-0.5">{{ $m->design_name }} ({{ $m->purity }})</div>
                        <div class="text-slate-500">Issued: {{ $m->issued_weight }}g · Artisan: {{ $m->artisan->name ?? '-' }}</div>
                        @if((float) $m->actual_weight > 0)
                            <div class="text-slate-500">Finished: {{ $m->actual_weight }}g · Loss: {{ $m->metal_loss }}g</div>
                        @endif
                        <div class="mt-2 flex items-center gap-1">
                            @if(! $m->isCompleted())
                                @can('module', 'manufacturing')
                                    <form action="{{ route('workshop.mfg.stage', $m) }}" method="POST" class="flex gap-1 flex-1">
                                        @csrf
                                        <select name="stage" aria-label="Stage for {{ $m->job_no }}" class="border rounded px-1.5 py-1 flex-1">
                                            <option value="{{ $m->stage }}" selected>{{ ucfirst(str_replace('_', ' ', $m->stage)) }} (no change)</option>
                                            @foreach($m->nextStages() as $st)
                                                <option value="{{ $st }}">{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" name="actual_weight" min="0.001" max="{{ $m->issued_weight }}" step="0.001" inputmode="decimal" placeholder="Finished g" aria-label="Finished weight in grams for {{ $m->job_no }} (needed to complete)" class="border rounded px-1.5 py-1 w-20">
                                        <button type="submit" class="btn bg-slate-800 hover:bg-slate-900 text-white px-2 py-1 rounded">Update</button>
                                    </form>
                                @endcan
                            @else
                                <span class="flex-1 text-slate-500">Completed{{ $m->completed_date ? ' '.$m->completed_date->format('d M Y') : '' }}</span>
                            @endif
                            @if(! $m->deletionBlocker())
                                @can('manage', 'manufacturing')
                                    <form action="{{ route('workshop.mfg.destroy', $m) }}" method="POST" class="inline" data-confirm="Delete manufacturing order {{ $m->job_no }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline px-1 py-1">Delete</button>
                                    </form>
                                @endcan
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No manufacturing jobs.</p>
                @endforelse
            </div>
            <div class="mt-4">{{ $manufacturingOrders->links() }}</div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Custom Jewellery Orders</h3>
            <div class="space-y-3 text-xs">
                @forelse($customOrders as $co)
                    @php
                        $nextStatuses = array_values(array_filter($co->nextStatuses(), fn ($st) => $st !== 'cancelled' || auth()->user()->can('manage', 'custom_orders')));
                    @endphp
                    <div class="border border-slate-200 rounded-lg p-3">
                        <div class="flex justify-between font-bold"><span>{{ $co->order_no }}</span><x-status-badge :status="$co->status" /></div>
                        <div class="font-medium mt-0.5">{{ $co->title }}</div>
                        <div class="text-slate-500">{{ $co->customer->name ?? '' }} · Est: @inr($co->estimated_amount, 0) (Adv: @inr($co->advance_paid, 0))</div>
                        <div class="mt-2 flex items-center gap-1">
                            @if($nextStatuses !== [])
                                @can('module', 'custom_orders')
                                    <form action="{{ route('workshop.custom.status', $co) }}" method="POST" class="flex gap-1 flex-1">
                                        @csrf
                                        <select name="status" aria-label="Next status for {{ $co->order_no }}" class="border rounded px-1.5 py-1 flex-1">
                                            @foreach($nextStatuses as $st)
                                                <option value="{{ $st }}">{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn bg-slate-800 hover:bg-slate-900 text-white px-2 py-1 rounded">Save</button>
                                    </form>
                                @endcan
                            @else
                                <span class="flex-1"></span>
                            @endif
                            @if(! $co->deletionBlocker())
                                @can('manage', 'custom_orders')
                                    <form action="{{ route('workshop.custom.destroy', $co) }}" method="POST" class="inline" data-confirm="Delete custom order {{ $co->order_no }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline px-1 py-1">Delete</button>
                                    </form>
                                @endcan
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No custom orders.</p>
                @endforelse
            </div>
            <div class="mt-4">{{ $customOrders->links() }}</div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Repair & Service Jobs</h3>
            <div class="space-y-3 text-xs">
                @forelse($repairJobs as $rj)
                    <div class="border border-slate-200 rounded-lg p-3">
                        <div class="flex justify-between font-bold"><span>{{ $rj->job_no }}</span><x-status-badge :status="$rj->status" /></div>
                        <div class="font-medium mt-0.5">{{ $rj->item_description }}</div>
                        <div class="text-slate-500">{{ $rj->customer->name ?? '' }} · Wt: {{ $rj->receiving_weight }}g · Paid @inr($rj->paid_amount, 0) of @inr($rj->repair_charges, 0)</div>
                        <div class="mt-2 flex items-center gap-1">
                            @if(! $rj->isDelivered())
                                @can('module', 'repairs')
                                    <form action="{{ route('workshop.repair.status', $rj) }}" method="POST" class="flex gap-1 flex-1">
                                        @csrf
                                        <select name="status" aria-label="Status for {{ $rj->job_no }}" class="border rounded px-1.5 py-1 flex-1">
                                            <option value="{{ $rj->status }}" selected>{{ ucfirst(str_replace('_', ' ', $rj->status)) }} (no change)</option>
                                            @foreach($rj->nextStatuses() as $st)
                                                <option value="{{ $st }}">{{ ucfirst(str_replace('_', ' ', $st)) }}{{ $st === 'delivered' && $rj->balanceDue() > 0 ? ' (after full payment)' : '' }}</option>
                                            @endforeach
                                        </select>
                                        @if($rj->balanceDue() > 0)
                                            <input type="number" name="paid_amount" min="0" max="{{ $rj->balanceDue() }}" step="0.01" inputmode="decimal" placeholder="Recv. ₹" aria-label="Amount received now for {{ $rj->job_no }} (due {{ \App\Modules\Core\Support\CurrencyFormatter::inr($rj->balanceDue(), 2) }})" class="border rounded px-1.5 py-1 w-20">
                                        @endif
                                        <button type="submit" class="btn bg-slate-800 hover:bg-slate-900 text-white px-2 py-1 rounded">Save</button>
                                    </form>
                                @endcan
                            @else
                                <span class="flex-1"></span>
                            @endif
                            @if(! $rj->deletionBlocker())
                                @can('manage', 'repairs')
                                    <form action="{{ route('workshop.repair.destroy', $rj) }}" method="POST" class="inline" data-confirm="Delete repair job {{ $rj->job_no }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline px-1 py-1">Delete</button>
                                    </form>
                                @endcan
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-4 text-center text-sm text-slate-500">No repair jobs.</p>
                @endforelse
            </div>
            <div class="mt-4">{{ $repairJobs->links() }}</div>
        </div>
    </div>
</div>
@endsection

@extends('core::layouts.app')

@section('header', 'Diamonds, Precious Stones & BIS Hallmarking (HUID)')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Diamonds & Precious Stones -->
    <div class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Add Certified Diamond / Gemstone</h2>
            <form action="{{ route('stones.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <div class="grid grid-cols-3 gap-2">
                    <x-select id="stone-type" label="Stone type" name="stone_type" class="border border-slate-300 rounded-lg px-2.5 py-2">
                        @foreach($stoneTypes as $stoneType)
                            <option value="{{ $stoneType }}" @selected(old('stone_type') === $stoneType)>{{ $stoneType }}</option>
                        @endforeach
                    </x-select>
                    <x-input id="stone-shape" label="Shape" name="shape" placeholder="Round, Oval" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="stone-cut" label="Cut" name="cut" placeholder="Ideal, Excellent" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input id="stone-color" label="Colour" name="color" placeholder="E, F, G" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="stone-clarity" label="Clarity" name="clarity" placeholder="VVS1, VS1" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="stone-carat" label="Carat weight" type="number" min="0" step="0.001" inputmode="decimal" name="carat_weight" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-input id="stone-lab" label="Certification lab" name="certification_lab" placeholder="IGI, GIA, SGL" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="stone-certificate" label="Certificate no." name="certificate_no" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-input id="stone-cost" label="Cost ₹" type="number" min="0" step="0.01" inputmode="decimal" name="cost_price" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="stone-price" label="Selling price ₹" type="number" min="0" step="0.01" inputmode="decimal" name="selling_price" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-700 text-white py-2 rounded-lg font-semibold">Add Stone to Vault</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Diamond & Gemstone Inventory</h3>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-2 py-2 text-left">Code</th>
                            <th class="px-2 py-2 text-left">Specs (4Cs)</th>
                            <th class="px-2 py-2 text-left">Cert #</th>
                            <th class="px-2 py-2 text-right">Price</th>
                            <th class="px-2 py-2 text-center">Status</th>
                            <th class="px-2 py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($stones as $s)
                            <tr>
                                <td class="px-2 py-2 font-bold">{{ $s->stone_code }}</td>
                                <td class="px-2 py-2">{{ $s->stone_type }} · {{ $s->carat_weight }}ct · {{ $s->color }}/{{ $s->clarity }}</td>
                                <td class="px-2 py-2">{{ $s->certification_lab }} {{ $s->certificate_no }}</td>
                                <td class="px-2 py-2 text-right font-semibold">@inr($s->selling_price, 0)</td>
                                <td class="px-2 py-2 text-center"><x-status-badge :status="$s->status" /></td>
                                <td class="px-2 py-2 text-right whitespace-nowrap">
                                    @can('manage', 'inventory')
                                        @if($s->status === 'in_stock' && ! $s->inventory_item_id)
                                            <form action="{{ route('stones.destroy', $s) }}" method="POST" class="inline" data-confirm="Delete diamond/gemstone {{ $s->stone_code }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:underline">Delete</button>
                                            </form>
                                        @else
                                            <span class="text-slate-400">{{ $s->inventoryItem->item_code ?? '' }}</span>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-500">No stones in stock.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Hallmarking & HUID -->
    <div class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">BIS Hallmarking & HUID Dispatch / Registration</h2>
            <form action="{{ route('hallmark.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <x-select id="hallmark-item" label="Piece" name="inventory_item_id" required class="w-full border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($items as $it)
                        <option value="{{ $it->id }}">{{ $it->item_code }} — {{ $it->product->name ?? '' }}</option>
                    @endforeach
                </x-select>
                <div class="grid grid-cols-2 gap-2">
                    <x-input id="hallmark-center" label="Hallmarking centre" name="center_name" required value="BIS Mumbai Assaying Center" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input id="hallmark-dispatch-date" label="Dispatch date" type="date" name="dispatch_date" required value="{{ date('Y-m-d') }}" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input id="hallmark-huid" label="HUID" name="huid" placeholder="6 characters" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-select id="hallmark-purity" label="Purity verified" name="purity_verified" class="border border-slate-300 rounded-lg px-2.5 py-2">
                        <option value="">Same as piece</option>
                        @foreach($purities as $purity)
                            <option value="{{ $purity }}" @selected(old('purity_verified') === $purity)>{{ $purity }}</option>
                        @endforeach
                    </x-select>
                    <x-input id="hallmark-charges" label="Charges ₹" type="number" min="0" step="0.01" inputmode="decimal" name="charges" value="45" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <x-select id="hallmark-status" label="Status" name="status" class="w-full border border-slate-300 rounded-lg px-3 py-2">
                    <option value="verified">Verified & HUID Linked</option>
                    <option value="received">Received from Center</option>
                    <option value="dispatched">Dispatched to Center</option>
                </x-select>
                <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white py-2 rounded-lg font-semibold">Save Hallmark Record</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-3">Hallmarking & HUID History</h3>
            <div class="table-scroll">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-2 py-2 text-left">Item</th>
                            <th class="px-2 py-2 text-left">Center</th>
                            <th class="px-2 py-2 text-left">HUID</th>
                            <th class="px-2 py-2 text-center">Status</th>
                            <th class="px-2 py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($hallmarks as $h)
                            <tr>
                                <td class="px-2 py-2 font-medium">{{ $h->inventoryItem->item_code ?? '' }}</td>
                                <td class="px-2 py-2">{{ $h->center_name }}</td>
                                <td class="px-2 py-2 font-mono font-bold text-amber-700">{{ $h->huid ?? '-' }}</td>
                                <td class="px-2 py-2 text-center"><x-status-badge :status="$h->status" /></td>
                                <td class="px-2 py-2 text-right whitespace-nowrap">
                                    @can('manage', 'inventory')
                                        @if(($h->inventoryItem->status ?? null) !== 'sold')
                                            <form action="{{ route('hallmark.destroy', $h) }}" method="POST" class="inline" data-confirm="Delete hallmark record #{{ $h->id }}{{ $h->huid && $h->huid === ($h->inventoryItem->huid ?? null) ? ' and unlink HUID '.$h->huid.' from the piece' : '' }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 hover:underline">Delete</button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-sm text-slate-500">No hallmarking records yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection


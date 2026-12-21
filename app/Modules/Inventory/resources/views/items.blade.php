@extends('core::layouts.app')

@section('header', 'Unique Item Inventory, Transfers & Stock Control')

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Register Individual Piece -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Register Unique Jewellery Piece</h2>
            <form action="{{ route('inventory.store') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <input type="hidden" name="_form" value="inventory.store">
                <x-select scope="inventory.store" id="item-product" label="Product" name="product_id" required class="border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($products as $p)
                        <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->purity }} {{ $p->metal_type }})</option>
                    @endforeach
                </x-select>
                <div class="grid grid-cols-2 gap-2">
                    <x-select scope="inventory.store" id="item-branch" label="Branch" name="branch_id" required class="border border-slate-300 rounded-lg px-2.5 py-2">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </x-select>
                    <x-select scope="inventory.store" id="item-counter" label="Counter" name="counter_id" class="border border-slate-300 rounded-lg px-2.5 py-2">
                        <option value="">None</option>
                        @foreach($counters as $c)
                            <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->branch->code ?? '' }})</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input scope="inventory.store" id="item-gross" label="Gross wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="gross_weight" required class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input scope="inventory.store" id="item-stone-weight" label="Stone wt (g)" type="number" min="0" step="0.001" inputmode="decimal" name="stone_weight" value="0" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                    <x-input scope="inventory.store" id="item-diamond-weight" label="Diamond (ct)" type="number" min="0" step="0.001" inputmode="decimal" name="diamond_weight" value="0" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <x-select scope="inventory.store" id="item-purity" label="Purity" name="purity" class="border border-slate-300 rounded-lg px-2.5 py-2">
                        <option value="">Same as product</option>
                        @foreach($purities as $purity)
                            <option value="{{ $purity }}" @selected(old('_form') === 'inventory.store' && old('purity') === $purity)>{{ $purity }}</option>
                        @endforeach
                    </x-select>
                    <x-input scope="inventory.store" id="item-huid" label="HUID" name="huid" placeholder="6 characters" class="border border-slate-300 rounded-lg px-2.5 py-2" />
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <x-input scope="inventory.store" id="item-cost" label="Cost ₹" type="number" min="0" step="0.01" inputmode="decimal" name="purchase_cost" value="0" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="inventory.store" id="item-stone-charge" label="Stone ₹" type="number" min="0" step="0.01" inputmode="decimal" name="stone_charge" value="0" class="border border-slate-300 rounded-lg px-2 py-2" />
                    <x-input scope="inventory.store" id="item-diamond-charge" label="Diamond ₹" type="number" min="0" step="0.01" inputmode="decimal" name="diamond_charge" value="0" class="border border-slate-300 rounded-lg px-2 py-2" />
                </div>
                <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white font-semibold py-2 rounded-lg">Register piece & generate barcode</button>
            </form>
        </div>

        <!-- Branch / Counter Transfer -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Inter-Branch / Counter Transfer</h2>
            <form action="{{ route('inventory.transfer') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <input type="hidden" name="_form" value="inventory.transfer">
                <x-select scope="inventory.transfer" id="transfer-item" label="Piece" name="inventory_item_id" required class="border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($items->where('status', 'available') as $it)
                        <option value="{{ $it->id }}">{{ $it->item_code }} — {{ $it->product->name ?? '' }} ({{ $it->branch->code ?? '' }})</option>
                    @endforeach
                </x-select>
                <x-select scope="inventory.transfer" id="transfer-branch" label="To branch" name="to_branch_id" required class="border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </x-select>
                <x-select scope="inventory.transfer" id="transfer-counter" label="To counter" name="to_counter_id" class="border border-slate-300 rounded-lg px-3 py-2">
                    <option value="">None</option>
                    @foreach($counters as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->branch->code ?? '' }})</option>
                    @endforeach
                </x-select>
                <x-input scope="inventory.transfer" id="transfer-notes" label="Notes" name="notes" class="border border-slate-300 rounded-lg px-3 py-2" />
                <button type="submit" class="btn w-full bg-slate-900 hover:bg-slate-800 text-white font-semibold py-2 rounded-lg">Transfer item</button>
            </form>

            <h3 class="text-xs font-semibold text-slate-600 uppercase mt-5 mb-2">Consumable Reorder Alerts</h3>
            <div class="space-y-1.5 text-xs">
                @forelse($consumables as $con)
                    <div class="flex justify-between {{ $con->quantity <= $con->reorder_level ? 'text-rose-600 font-semibold' : 'text-slate-600' }}">
                        <span>{{ $con->name }}</span>
                        <span>{{ $con->quantity }} {{ $con->unit }} (Min: {{ $con->reorder_level }})</span>
                    </div>
                @empty
                    <p class="text-slate-500">No consumables tracked yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Stock Adjustment & Verification -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Stock Adjustment & Audit</h2>
            <form action="{{ route('inventory.adjust') }}" method="POST" class="space-y-2.5 text-xs">
                @csrf
                <input type="hidden" name="_form" value="inventory.adjust">
                <x-select scope="inventory.adjust" id="adjust-item" label="Piece" name="inventory_item_id" required class="border border-slate-300 rounded-lg px-3 py-2">
                    @foreach($items->where('status', '!=', 'sold') as $it)
                        <option value="{{ $it->id }}">{{ $it->item_code }} — {{ $it->net_weight }}g ({{ $it->status }})</option>
                    @endforeach
                </x-select>
                <x-select scope="inventory.adjust" id="adjust-type" label="Adjustment" name="type" class="border border-slate-300 rounded-lg px-3 py-2">
                    <option value="verification">Physical stock verification</option>
                    <option value="weight_correction">Weight correction</option>
                    <option value="damaged">Mark damaged</option>
                    <option value="lost">Mark lost</option>
                    <option value="found">Mark found</option>
                </x-select>
                <x-input scope="inventory.adjust" id="adjust-weight" label="Corrected net weight (g, optional)" type="number" min="0" step="0.001" inputmode="decimal" name="new_weight" class="border border-slate-300 rounded-lg px-3 py-2" />
                <x-input scope="inventory.adjust" id="adjust-reason" label="Reason" name="reason" required placeholder="e.g. Monthly audit" class="border border-slate-300 rounded-lg px-3 py-2" />
                <button type="submit" class="btn w-full bg-slate-800 hover:bg-slate-700 text-white font-semibold py-2 rounded-lg">Record adjustment</button>
            </form>
        </div>
    </div>

    <!-- Inventory Table -->
    <div class="bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-base font-semibold text-slate-800">Individual Jewellery Pieces (Item-Level Vault)</h2>
            <form method="GET" class="flex flex-wrap gap-2 text-xs">
                <input type="search" name="search" value="{{ request('search') }}" aria-label="Search pieces" placeholder="Item code, barcode, HUID" class="border border-slate-300 rounded-lg px-3 py-1.5">
                <select name="branch_id" aria-label="Filter by branch" class="border border-slate-300 rounded-lg px-2.5 py-1.5">
                    <option value="">All Branches</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ request('branch_id') == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
                <select name="status" aria-label="Filter by status" class="border border-slate-300 rounded-lg px-2.5 py-1.5">
                    <option value="">All Status</option>
                    @foreach(['available', 'reserved', 'sold', 'damaged', 'lost'] as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <button class="btn bg-slate-800 hover:bg-slate-900 text-white px-3 py-1.5 rounded-lg">Filter</button>
            </form>
        </div>

        <div class="table-scroll">
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase bg-slate-50">
                    <tr>
                        <th class="px-3 py-2 text-left">Item / Barcode</th>
                        <th class="px-3 py-2 text-left">Product</th>
                        <th class="px-3 py-2 text-left">Branch / Counter</th>
                        <th class="px-3 py-2 text-right">Gross / Net Wt</th>
                        <th class="px-3 py-2 text-left">HUID</th>
                        <th class="px-3 py-2 text-center">Status</th>
                        <th class="px-3 py-2 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $it)
                        <tr>
                            <td class="px-3 py-2">
                                <div class="font-bold text-xs text-slate-900">{{ $it->item_code }}</div>
                                <div class="font-mono text-[11px] text-slate-400">{{ $it->barcode }}</div>
                            </td>
                            <td class="px-3 py-2">
                                <div class="font-medium">{{ $it->product->name ?? '' }}</div>
                                <div class="text-xs text-slate-400">{{ $it->product->metal_type ?? '' }} · {{ $it->purity }}</div>
                            </td>
                            <td class="px-3 py-2 text-xs">{{ $it->branch->code ?? '' }} · {{ $it->counter->name ?? '-' }}</td>
                            <td class="px-3 py-2 text-right text-xs">
                                <div>G: {{ number_format($it->gross_weight, 3) }}g</div>
                                <div class="font-semibold text-amber-700">N: {{ number_format($it->net_weight, 3) }}g</div>
                            </td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $it->huid ?? '-' }}</td>
                            <td class="px-3 py-2 text-center">
                                <x-status-badge :status="$it->status" />
                            </td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @can('manage', 'inventory')
                                    @if($it->isDeletable())
                                        <form action="{{ route('inventory.destroy', $it) }}" method="POST" class="inline" data-confirm="Delete piece {{ $it->item_code }} ({{ $it->net_weight }}g)?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs bg-rose-50 text-rose-600 border border-rose-200 hover:bg-rose-600 hover:text-white px-2 py-0.5 rounded transition">Delete</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-sm text-slate-500">No pieces registered yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $items->links() }}</div>
    </div>
</div>
@endsection


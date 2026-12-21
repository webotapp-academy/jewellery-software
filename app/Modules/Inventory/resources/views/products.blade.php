@extends('core::layouts.app')

@section('header', 'Product & Jewellery Master')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 h-fit">
        <h2 class="text-base font-semibold text-slate-800 mb-4">Add Jewellery Product</h2>
        <form action="{{ route('products.store') }}" method="POST" class="space-y-3 text-sm">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <x-input id="product-sku" label="SKU" name="sku" required placeholder="e.g. SKU-RNG-009" class="border border-slate-300 rounded-lg px-3 py-2 text-xs" />
                <x-select id="product-category" label="Category" name="category_id" class="border border-slate-300 rounded-lg px-2.5 py-2 text-xs">
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </x-select>
            </div>
            <x-input id="product-name" label="Product name" name="name" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" />
            <div class="grid grid-cols-3 gap-2">
                <x-select id="product-type" label="Type" name="product_type" class="border border-slate-300 rounded-lg px-2 py-2 text-xs">
                    <option>Ring</option><option>Necklace</option><option>Chain</option><option>Bracelet</option><option>Earrings</option><option>Bangles</option><option>Pendant</option><option>Coins</option>
                </x-select>
                <x-select id="product-metal" label="Metal" name="metal_type" class="border border-slate-300 rounded-lg px-2 py-2 text-xs">
                    @foreach($metals as $metal)
                        <option value="{{ $metal }}" @selected(old('metal_type') === $metal)>{{ $metal }}</option>
                    @endforeach
                </x-select>
                <x-select id="product-purity" label="Purity" name="purity" class="border border-slate-300 rounded-lg px-2 py-2 text-xs">
                    @foreach($purities as $purity)
                        <option value="{{ $purity }}" @selected(old('purity', '22K') === $purity)>{{ $purity }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <x-select id="product-making-type" label="Making type" name="making_charge_type" class="border border-slate-300 rounded-lg px-2 py-2 text-xs">
                    <option value="per_gram">₹/Gram</option>
                    <option value="percentage">% Gold</option>
                    <option value="fixed">Fixed ₹</option>
                </x-select>
                <x-input id="product-making-value" label="Making value" type="number" min="0" step="0.01" inputmode="decimal" name="making_charge_value" required class="border border-slate-300 rounded-lg px-2.5 py-2 text-xs" />
                <x-input id="product-wastage" label="Wastage %" type="number" min="0" step="0.1" inputmode="decimal" name="wastage_pct" value="2.0" class="border border-slate-300 rounded-lg px-2.5 py-2 text-xs" />
            </div>
            <x-select id="product-supplier" label="Supplier" name="supplier_id" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs">
                <option value="">None</option>
                @foreach($suppliers as $s)
                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                @endforeach
            </x-select>
            <x-textarea id="product-description" label="Description" name="description" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-xs" />
            <button type="submit" class="btn w-full bg-amber-600 hover:bg-amber-700 text-white py-2 rounded-lg text-xs font-semibold">Save Product</button>
        </form>
    </div>

    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-base font-semibold text-slate-800">Product Catalog</h2>
            <form method="GET" class="flex gap-2">
                <input type="search" name="search" value="{{ request('search') }}" aria-label="Search products" placeholder="SKU or name" class="border border-slate-300 rounded-lg px-3 py-1.5 text-xs">
                <button type="submit" class="btn bg-slate-800 hover:bg-slate-900 text-white px-3 py-1.5 rounded-lg text-xs">Filter</button>
            </form>
        </div>
        <div class="table-scroll">
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase bg-slate-50">
                    <tr>
                        <th class="px-3 py-2 text-left">SKU</th>
                        <th class="px-3 py-2 text-left">Product</th>
                        <th class="px-3 py-2 text-left">Metal / Purity</th>
                        <th class="px-3 py-2 text-left">Making Charge</th>
                        <th class="px-3 py-2 text-center">In Stock</th>
                        <th class="px-3 py-2 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($products as $p)
                        <tr>
                            <td class="px-3 py-2 font-mono text-xs">{{ $p->sku }}</td>
                            <td class="px-3 py-2">
                                <div class="font-medium text-slate-800">{{ $p->name }}</div>
                                <div class="text-xs text-slate-400">{{ $p->category->name ?? '' }} · {{ $p->product_type }}</div>
                            </td>
                            <td class="px-3 py-2 text-xs">{{ $p->metal_type }} <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">{{ $p->purity }}</span></td>
                            <td class="px-3 py-2 text-xs">{{ $p->making_charge_value }} ({{ $p->making_charge_type }}) · W: {{ $p->wastage_pct }}%</td>
                            <td class="px-3 py-2 text-center font-bold {{ $p->available_count > 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ $p->available_count }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                @can('manage', 'inventory')
                                    @if($p->isDeletable())
                                        <form action="{{ route('products.destroy', $p) }}" method="POST" class="inline" data-confirm="Are you sure you want to delete product {{ $p->sku }} ({{ $p->name }})?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs bg-rose-50 text-rose-600 border border-rose-200 hover:bg-rose-600 hover:text-white px-2 py-0.5 rounded transition">Delete</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-slate-500">No products yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    </div>
</div>
@endsection


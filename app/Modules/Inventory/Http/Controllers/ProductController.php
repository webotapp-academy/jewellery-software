<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Inventory\Actions\CreateProduct;
use App\Modules\Inventory\Actions\DeleteProduct;
use App\Modules\Inventory\Http\Requests\StoreProductRequest;
use App\Modules\Inventory\Models\Category;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Support\MetalPurities;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value();

        $products = Product::with(['category', 'supplier'])
            ->withCount(['inventoryItems as available_count' => fn ($query) => $query->where('status', 'available')])
            ->withCount(array_keys(Product::DELETE_GUARDS))
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('inventory::products', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'metals' => MetalPurities::metals(),
            'purities' => MetalPurities::purities(),
        ]);
    }

    public function store(StoreProductRequest $request, CreateProduct $createProduct): RedirectResponse
    {
        $product = $createProduct->handle($request->validated());

        return back()->with('success', "Product {$product->sku} created.");
    }

    public function destroy(Product $product, DeleteProduct $deleteProduct): RedirectResponse
    {
        $label = $deleteProduct->handle($product);

        return back()->with('success', ucfirst($label).' deleted.');
    }
}

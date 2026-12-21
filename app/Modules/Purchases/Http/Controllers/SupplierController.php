<?php

namespace App\Modules\Purchases\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Purchases\Actions\CreateSupplier;
use App\Modules\Purchases\Actions\DeleteSupplier;
use App\Modules\Purchases\Http\Requests\StoreSupplierRequest;
use App\Modules\Purchases\Models\Supplier;
use Illuminate\Http\RedirectResponse;

class SupplierController extends Controller
{
    public function store(StoreSupplierRequest $request, CreateSupplier $createSupplier): RedirectResponse
    {
        $supplier = $createSupplier->handle($request->validated());

        return back()->with('success', "Supplier {$supplier->name} registered as {$supplier->code}.");
    }

    public function destroy(Supplier $supplier, DeleteSupplier $deleteSupplier): RedirectResponse
    {
        $deleteSupplier->handle($supplier);

        return back()->with('success', "Supplier {$supplier->name} deleted successfully.");
    }
}

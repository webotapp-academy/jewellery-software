<?php

namespace App\Modules\Purchases\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Purchases\Actions\RecordSupplierPayment;
use App\Modules\Purchases\Http\Requests\StoreSupplierPaymentRequest;
use Illuminate\Http\RedirectResponse;

class SupplierPaymentController extends Controller
{
    public function store(StoreSupplierPaymentRequest $request, RecordSupplierPayment $recordSupplierPayment): RedirectResponse
    {
        $recordSupplierPayment->handle($request->validated());

        return back()->with('success', 'Supplier payment recorded.');
    }
}

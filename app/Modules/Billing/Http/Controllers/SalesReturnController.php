<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\CreateSalesReturn;
use App\Modules\Billing\Actions\DeleteSalesReturn;
use App\Modules\Billing\Http\Requests\StoreSalesReturnRequest;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class SalesReturnController extends Controller
{
    public function store(StoreSalesReturnRequest $request, CreateSalesReturn $create): RedirectResponse
    {
        $return = $create->handle($request->validated(), $request->user());

        return back()->with('success', $return->status === 'approved'
            ? "Sales return {$return->return_no} approved. The invoice is marked returned and its pieces are back in stock."
            : "Sales return {$return->return_no} sent for manager approval.");
    }

    public function destroy(SalesReturn $salesReturn, DeleteSalesReturn $delete): RedirectResponse
    {
        $delete->handle($salesReturn);

        return back()->with('success', "Sales return {$salesReturn->return_no} deleted.");
    }
}

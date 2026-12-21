<?php

namespace App\Modules\Schemes\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Schemes\Actions\CollectSchemeInstallment;
use App\Modules\Schemes\Http\Requests\PayInstallmentRequest;
use App\Modules\Schemes\Models\SchemeInstallment;
use Illuminate\Http\RedirectResponse;

class SchemeInstallmentController extends Controller
{
    public function pay(SchemeInstallment $installment, PayInstallmentRequest $request, CollectSchemeInstallment $collectSchemeInstallment): RedirectResponse
    {
        $paid = $collectSchemeInstallment->handle($installment, $request->validated('method'));

        $method = SchemeInstallment::METHODS[$paid->method];

        return back()->with('success', "Installment #{$paid->installment_no} collected by {$method}, receipt {$paid->receipt_no}.");
    }
}

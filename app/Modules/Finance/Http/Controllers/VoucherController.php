<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Finance\Actions\DeleteVoucher;
use App\Modules\Finance\Actions\PostVoucher;
use App\Modules\Finance\Http\Requests\StoreVoucherRequest;
use App\Modules\Finance\Models\Voucher;
use Illuminate\Http\RedirectResponse;

class VoucherController extends Controller
{
    public function store(StoreVoucherRequest $request, PostVoucher $postVoucher): RedirectResponse
    {
        $voucher = $postVoucher->handle($request->validated(), $request->user());

        return back()->with('success', "Voucher {$voucher->voucher_no} posted.");
    }

    public function destroy(Voucher $voucher, DeleteVoucher $deleteVoucher): RedirectResponse
    {
        $deleteVoucher->handle($voucher);

        return back()->with('success', $voucher->balance_applied
            ? "Voucher {$voucher->voucher_no} deleted and its balance change reversed."
            : "Voucher {$voucher->voucher_no} deleted. It had changed no balances.");
    }
}

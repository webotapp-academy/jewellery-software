<?php

namespace App\Modules\OldGold\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Crm\Models\Customer;
use App\Modules\OldGold\Actions\DeleteOldGoldPurchase;
use App\Modules\OldGold\Actions\RegisterOldGoldPurchase;
use App\Modules\OldGold\Actions\TransferOldGoldToRefinery;
use App\Modules\OldGold\Http\Requests\StoreOldGoldPurchaseRequest;
use App\Modules\OldGold\Http\Requests\TransferToRefineryRequest;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Rates\Models\MetalRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class OldGoldController extends Controller
{
    public function index(): View
    {
        $purchases = OldGoldPurchase::with(['customer', 'branch'])->latest()->paginate(20);
        $customers = Customer::orderBy('name')->get();
        $branches = Branch::where('is_active', true)->get();
        $rate24k = MetalRate::latestRate('Gold', '24K', Auth::user()->branch_id);

        return view('old-gold::index', compact('purchases', 'customers', 'branches', 'rate24k'));
    }

    public function store(StoreOldGoldPurchaseRequest $request, RegisterOldGoldPurchase $register): RedirectResponse
    {
        $record = $register->handle($request->validated(), $request->user());

        return back()->with('success', "Old gold receipt {$record->receipt_no} created (Valuation: ".CurrencyFormatter::inr($record->valuation_amount, 2).')'
            .($record->status === 'pending_approval' ? ' and sent for manager approval.' : '.'));
    }

    public function transferRefinery(OldGoldPurchase $oldGoldPurchase, TransferToRefineryRequest $request, TransferOldGoldToRefinery $transfer): RedirectResponse
    {
        $record = $transfer->handle($oldGoldPurchase, $request->validated('refinery_name'));

        return back()->with('success', "{$record->receipt_no} transferred to {$record->refinery_name}.");
    }

    public function destroy(OldGoldPurchase $oldGoldPurchase, DeleteOldGoldPurchase $delete): RedirectResponse
    {
        $delete->handle($oldGoldPurchase);

        return back()->with('success', "Old gold record {$oldGoldPurchase->receipt_no} deleted.");
    }
}

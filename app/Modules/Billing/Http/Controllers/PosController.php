<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\CheckoutInvoice;
use App\Modules\Billing\Http\Requests\CalculateInvoiceRequest;
use App\Modules\Billing\Http\Requests\CheckoutRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Support\InvoicePricer;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrencyFormatter;
use App\Modules\Crm\Models\Customer;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\OldGold\Models\OldGoldPurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(InvoicePricer $pricer): View
    {
        $branchId = Auth::user()->branch_id ?? Branch::first()?->id;
        $branches = Branch::where('is_active', true)->get();
        $customers = Customer::orderBy('name')->get();
        $salespersons = User::whereIn('role', ['salesperson', 'manager', 'admin'])->get();

        $availableItems = InventoryItem::with('product')
            ->where('status', 'available')
            ->get()
            ->map(fn (InventoryItem $item): array => [
                'id' => $item->id,
                'branch_id' => $item->branch_id,
                'item_code' => $item->item_code,
                'barcode' => $item->barcode,
                'huid' => $item->huid,
                'name' => $item->product->name ?? $item->item_code,
            ] + $pricer->stockLine($item, (int) $item->branch_id))
            ->values();

        $oldGoldAvailable = OldGoldPurchase::with('customer:id,name')
            ->whereIn('status', ['approved', 'refinery_transferred'])
            ->where('settlement_type', 'exchange')
            ->whereNull('invoice_id')
            ->latest()
            ->get()
            ->map(fn (OldGoldPurchase $receipt): array => [
                'id' => $receipt->id,
                'receipt_no' => $receipt->receipt_no,
                'customer_id' => $receipt->customer_id,
                'customer_name' => $receipt->customer->name ?? 'Walk-in',
                'valuation_amount' => (float) $receipt->valuation_amount,
            ])
            ->values();

        $recentInvoices = Invoice::with(['customer', 'branch'])->latest('billed_at')->take(10)->get();
        $customItemRate = $branchId ? $pricer->rateFor('Gold', '22K', (int) $branchId) : 0.0;

        return view('billing::pos', compact(
            'branchId', 'branches', 'customers', 'salespersons',
            'availableItems', 'recentInvoices', 'oldGoldAvailable', 'customItemRate'
        ));
    }

    /**
     * The totals checkout would save for this bill. 422 with field errors when checkout would refuse it.
     */
    public function calculatePreview(CalculateInvoiceRequest $request, InvoicePricer $pricer): JsonResponse
    {
        return response()->json($pricer->price($request->validated())['totals']);
    }

    public function store(CheckoutRequest $request, CheckoutInvoice $checkout): RedirectResponse
    {
        ['invoice' => $invoice, 'change' => $change] = $checkout->handle($request->validated(), $request->user());

        $message = $invoice->invoice_type === 'estimate'
            ? "Estimate {$invoice->invoice_no} saved. No stock was sold and no payment was recorded."
            : "Invoice {$invoice->invoice_no} generated successfully!";

        if ($change > 0) {
            $message .= ' Return change of '.CurrencyFormatter::inr($change, 2).' to the customer.';
        }

        return redirect()->route('pos.invoice', ['invoice' => $invoice->id])->with('success', $message);
    }
}

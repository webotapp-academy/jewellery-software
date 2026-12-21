<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Actions\DeleteInvoice;
use App\Modules\Billing\Http\Requests\CancelInvoiceRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\SalesReturn;
use App\Modules\Core\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $invoices = Invoice::with(['customer', 'branch', 'salesperson'])
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->when($request->string('search')->toString(), fn ($query, string $search) => $query->where('invoice_no', 'like', "%{$search}%"))
            ->latest('billed_at')
            ->paginate(25);

        $returns = SalesReturn::with(['invoice', 'customer', 'branch'])->latest()->take(15)->get();

        return view('billing::invoices', compact('invoices', 'returns'));
    }

    public function show(Invoice $invoice, Request $request): View
    {
        $invoice->load(['branch', 'customer', 'salesperson', 'cashier', 'items.inventoryItem', 'payments']);
        $format = $request->get('format') === 'thermal' ? 'thermal' : 'a4';

        return view('billing::invoice', compact('invoice', 'format'));
    }

    public function cancel(Invoice $invoice, CancelInvoiceRequest $request, CancelInvoice $cancel): RedirectResponse
    {
        $restored = $cancel->handle($invoice, $request->validated('reason'), $request->user());

        return back()->with('success', "Invoice {$invoice->invoice_no} cancelled. ".($restored === []
            ? 'No pieces needed restoring.'
            : count($restored).' piece(s) back in stock.'));
    }

    public function destroy(Invoice $invoice, DeleteInvoice $delete): RedirectResponse
    {
        $delete->handle($invoice);

        return back()->with('success', "Invoice {$invoice->invoice_no} deleted.");
    }
}

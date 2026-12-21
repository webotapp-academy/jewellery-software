<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\FinancialAccount;
use App\Modules\Finance\Models\Voucher;
use App\Modules\Purchases\Models\PurchaseInvoice;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(): View
    {
        return view('finance::index', [
            'accounts' => FinancialAccount::orderBy('code')->get(),
            'vouchers' => Voucher::with(['account', 'contraAccount', 'branch'])->latest('voucher_date')->latest('id')->take(25)->get(),
            'expenses' => Expense::with('branch')->latest('expense_date')->latest('id')->take(20)->get(),
            'branches' => Branch::where('is_active', true)->get(),
            'voucherTypes' => Voucher::TYPES,
            'paidViaOptions' => Expense::PAID_VIA,
            ...$this->totals(),
        ]);
    }

    /**
     * Headline figures in three aggregate queries (sales, purchases, expenses) instead of one per figure.
     *
     * @return array{totalSales: float, totalMakingRevenue: float, totalCgst: float, totalSgst: float, totalIgst: float, netReceivables: float, totalPurchases: float, inputGst: float, netPayables: float, totalExpenses: float}
     */
    private function totals(): array
    {
        $sales = Invoice::where('status', '!=', 'cancelled')
            ->selectRaw('COALESCE(SUM(grand_total), 0) as sales, COALESCE(SUM(making_total), 0) as making, COALESCE(SUM(cgst_amount), 0) as cgst, COALESCE(SUM(sgst_amount), 0) as sgst, COALESCE(SUM(igst_amount), 0) as igst, COALESCE(SUM(balance_due), 0) as receivable')
            ->toBase()
            ->first();

        $purchases = PurchaseInvoice::query()
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(gst_amount), 0) as gst, COALESCE(SUM(total_amount - paid_amount), 0) as due')
            ->toBase()
            ->first();

        return [
            'totalSales' => (float) $sales->sales,
            'totalMakingRevenue' => (float) $sales->making,
            'totalCgst' => (float) $sales->cgst,
            'totalSgst' => (float) $sales->sgst,
            'totalIgst' => (float) $sales->igst,
            'netReceivables' => (float) $sales->receivable,
            'totalPurchases' => (float) $purchases->total,
            'inputGst' => (float) $purchases->gst,
            'netPayables' => (float) $purchases->due,
            'totalExpenses' => (float) Expense::sum('amount'),
        ];
    }
}

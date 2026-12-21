<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\CountedSales;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Purchases\Models\PurchaseInvoice;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /**
     * Sales figures exclude cancelled invoices and estimates. All totals are SQL aggregates.
     */
    public function index(): View
    {
        $now = now();

        $dailySales = CountedSales::apply(Invoice::query())
            ->whereBetween('billed_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
            ->sum('grand_total');
        $monthlySales = CountedSales::apply(Invoice::query())
            ->whereBetween('billed_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->sum('grand_total');

        $puritySales = CountedSales::apply(
            InvoiceItem::query()->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
        )
            ->select('invoice_items.purity', DB::raw('SUM(invoice_items.net_weight) as weight'), DB::raw('SUM(invoice_items.line_total) as total'))
            ->groupBy('invoice_items.purity')
            ->get();

        $metalStock = InventoryItem::join('products', 'inventory_items.product_id', '=', 'products.id')
            ->where('inventory_items.status', 'available')
            ->select('products.metal_type', 'inventory_items.purity', DB::raw('COUNT(*) as pieces'), DB::raw('SUM(inventory_items.net_weight) as net_weight'))
            ->groupBy('products.metal_type', 'inventory_items.purity')
            ->get();

        $branchComparison = Branch::withSum(['invoices as sales' => fn ($query) => CountedSales::apply($query)], 'grand_total')
            ->withSum(['invoices as making_revenue' => fn ($query) => CountedSales::apply($query)], 'making_total')
            ->get();

        $staffPerformance = User::whereIn('role', ['salesperson', 'manager', 'admin'])
            ->withCount(['salesInvoices as invoice_count' => fn ($query) => CountedSales::apply($query)])
            ->withSum(['salesInvoices as total_sales' => fn ($query) => CountedSales::apply($query)], 'grand_total')
            ->get();

        $oldGoldTotal = OldGoldPurchase::whereIn('status', CountedSales::OLD_GOLD_ACCEPTED_STATUSES)->sum('valuation_amount');
        $purchaseTotal = PurchaseInvoice::sum('total_amount');

        return view('admin::reports', compact(
            'dailySales', 'monthlySales', 'puritySales', 'metalStock',
            'branchComparison', 'staffPerformance', 'oldGoldTotal', 'purchaseTotal'
        ));
    }
}

<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Modules\Admin\Support\CountedSales;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Dashboard\Support\StockValuation;
use App\Modules\Inventory\Models\Consumable;
use App\Modules\Inventory\Models\DiamondStone;
use App\Modules\OldGold\Models\OldGoldPurchase;
use App\Modules\Purchases\Models\PurchaseInvoice;
use App\Modules\Rates\Models\MetalRate;
use App\Modules\Workshop\Models\CustomOrder;
use App\Modules\Workshop\Models\RepairJob;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $branchId = $this->branchFilter($request);
        $today = today();

        $invoiceQuery = CountedSales::apply(Invoice::query())
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId));

        $todaySales = (clone $invoiceQuery)->whereDate('billed_at', $today)->sum('grand_total');
        $totalSales = (clone $invoiceQuery)->sum('grand_total');
        $outstandingCustomer = (clone $invoiceQuery)->sum('balance_due');

        $metalSales = InvoiceItem::whereHas('invoice', fn ($query) => CountedSales::apply($query)->when($branchId, fn ($branch) => $branch->where('branch_id', $branchId)))
            ->select('metal_type', DB::raw('SUM(line_total) as total'), DB::raw('SUM(net_weight) as weight'))
            ->groupBy('metal_type')
            ->get()
            ->keyBy('metal_type');

        $diamondSales = InvoiceItem::whereHas('invoice', fn ($query) => CountedSales::apply($query)->when($branchId, fn ($branch) => $branch->where('branch_id', $branchId)))
            ->where('diamond_charge', '>', 0)
            ->sum('line_total');

        $goldRate22 = MetalRate::latestRate('Gold', '22K', $branchId);
        $goldRate24 = MetalRate::latestRate('Gold', '24K', $branchId);
        $silverRate = MetalRate::latestRate('Silver', '999', $branchId);
        $platinumRate = MetalRate::latestRate('Platinum', '950', $branchId);

        $valuation = StockValuation::calculate($branchId, $goldRate22);
        $stockValuation = $valuation['value'];
        $availablePieces = $valuation['pieces'];
        $goldWeight = $valuation['gold_weight'];
        $silverWeight = $valuation['silver_weight'];
        $unpricedMetals = $valuation['unpriced_metals'];

        $diamondCarats = DiamondStone::where('status', 'in_stock')->sum('carat_weight');

        $totalPurchaseValue = PurchaseInvoice::when($branchId, fn ($query) => $query->where('branch_id', $branchId))->sum('total_amount');
        $supplierOutstanding = PurchaseInvoice::when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as due')
            ->value('due');

        $pendingOrders = CustomOrder::whereIn('status', ['pending_approval', 'approved', 'in_production'])
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))->count();
        $pendingRepairs = RepairJob::whereIn('status', ['received', 'in_progress', 'qc'])
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))->count();
        $oldGoldCount = OldGoldPurchase::when($branchId, fn ($query) => $query->where('branch_id', $branchId))->count();
        $oldGoldValue = OldGoldPurchase::when($branchId, fn ($query) => $query->where('branch_id', $branchId))->sum('valuation_amount');

        $todayProfitEstimate = (clone $invoiceQuery)->whereDate('billed_at', $today)->sum('making_total') * 0.75;

        $branchSales = Branch::withSum(['invoices as total_sales' => fn ($query) => CountedSales::apply($query)], 'grand_total')->get();
        $staffSales = User::whereIn('role', ['salesperson', 'manager', 'admin'])
            ->withSum(['salesInvoices as total_sales' => fn ($query) => CountedSales::apply($query)], 'grand_total')
            ->orderByDesc('total_sales')
            ->take(5)
            ->get();

        // The latest ten approved 24K rates in effect, shown oldest to newest.
        $rateHistory = MetalRate::where('metal_type', 'Gold')
            ->where('purity', '24K')
            ->where('status', 'approved')
            ->where('effective_at', '<=', now())
            ->orderByDesc('effective_at')
            ->orderByDesc('id')
            ->take(10)
            ->get()
            ->reverse()
            ->values();

        $pendingApprovals = ApprovalRequest::where('status', 'pending')->count();
        $lowConsumables = Consumable::whereColumn('quantity', '<=', 'reorder_level')->count();
        $recentInvoices = (clone $invoiceQuery)->with(['customer', 'branch'])->latest('billed_at')->take(6)->get();
        $branches = Branch::where('is_active', true)->get();

        return view('dashboard::index', compact(
            'branches', 'branchId', 'todaySales', 'totalSales', 'outstandingCustomer',
            'metalSales', 'diamondSales', 'goldWeight', 'silverWeight', 'stockValuation',
            'diamondCarats', 'totalPurchaseValue', 'supplierOutstanding', 'pendingOrders',
            'pendingRepairs', 'oldGoldCount', 'oldGoldValue', 'todayProfitEstimate',
            'goldRate24', 'goldRate22', 'silverRate', 'platinumRate',
            'branchSales', 'staffSales', 'rateHistory', 'pendingApprovals',
            'lowConsumables', 'recentInvoices', 'availablePieces', 'unpricedMetals'
        ));
    }

    /**
     * The branch to filter by, or null for all branches. An id that isn't a whole number or doesn't match
     * a branch is ignored rather than showing an empty dashboard.
     */
    private function branchFilter(Request $request): ?int
    {
        $raw = $request->query('branch_id');

        if (! is_string($raw) || ! ctype_digit($raw)) {
            return null;
        }

        $branchId = (int) $raw;

        return Branch::whereKey($branchId)->exists() ? $branchId : null;
    }
}

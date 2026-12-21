<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Actions\CreateBranch;
use App\Modules\Admin\Actions\DeleteBranch;
use App\Modules\Admin\Http\Requests\StoreBranchRequest;
use App\Modules\Admin\Support\CountedSales;
use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Counter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function index(): View
    {
        $branches = Branch::withCount(['users', 'inventoryItems', 'invoices'])
            ->withSum(['invoices as total_sales' => fn ($query) => CountedSales::apply($query)], 'grand_total')
            ->withSum(['inventoryItems as total_net_weight' => fn ($query) => $query->where('status', 'available')], 'net_weight')
            ->get();
        $counters = Counter::with('branch')->get();

        return view('admin::branches', compact('branches', 'counters'));
    }

    public function store(StoreBranchRequest $request, CreateBranch $createBranch): RedirectResponse
    {
        $createBranch->handle($request->validated());

        return back()->with('success', 'Showroom branch created.');
    }

    public function destroy(Request $request, Branch $branch, DeleteBranch $deleteBranch): RedirectResponse
    {
        $name = $deleteBranch->handle($branch, $request->user());

        return back()->with('success', "Branch {$name} deleted successfully.");
    }
}

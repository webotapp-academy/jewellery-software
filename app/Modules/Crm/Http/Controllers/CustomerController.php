<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Crm\Actions\DeleteCustomer;
use App\Modules\Crm\Actions\RegisterCustomer;
use App\Modules\Crm\Http\Requests\StoreCustomerRequest;
use App\Modules\Crm\Models\Customer;
use App\Modules\Crm\Models\CustomerFeedback;
use App\Modules\Crm\Models\MarketingCampaign;
use App\Modules\Crm\Support\UpcomingEventsBoard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request, UpcomingEventsBoard $board): View
    {
        $customers = Customer::withCount('invoices')
            ->withSum('invoices', 'grand_total')
            ->when($this->queryString($request, 'tier'), fn (Builder $query, string $tier) => $query->where('group_tier', $tier))
            ->when(trim($this->queryString($request, 'search')), function (Builder $query, string $search): void {
                $query->where(fn (Builder $match) => $match->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $window = $this->queryString($request, 'window');
        $window = array_key_exists($window, UpcomingEventsBoard::WINDOWS) ? $window : '7days';
        $eventType = $this->queryString($request, 'event_type');
        $eventType = in_array($eventType, UpcomingEventsBoard::EVENT_TYPES, true) ? $eventType : 'all';

        ['events' => $upcomingEvents, 'stats' => $stats] = $board->build($window, $eventType);

        $campaigns = MarketingCampaign::latest()->take(10)->get();
        $feedbacks = CustomerFeedback::with(['customer', 'invoice'])->latest()->take(10)->get();

        return view('crm::index', compact('customers', 'upcomingEvents', 'stats', 'window', 'eventType', 'campaigns', 'feedbacks'));
    }

    public function store(StoreCustomerRequest $request, RegisterCustomer $registerCustomer): RedirectResponse
    {
        $customer = $registerCustomer->handle($request->validated());

        return back()->with('success', "Customer {$customer->name} ({$customer->customer_code}) added.");
    }

    public function show(Customer $customer): View
    {
        $customer->load(['invoices.items', 'oldGoldPurchases', 'goldSchemes', 'loyaltyTransactions', 'wishlists.product']);

        return view('crm::show', compact('customer'));
    }

    public function destroy(Customer $customer, DeleteCustomer $deleteCustomer): RedirectResponse
    {
        $deleteCustomer->handle($customer);

        return back()->with('success', "Customer {$customer->name} deleted successfully.");
    }

    /**
     * A query-string filter as text; anything else (missing, or an array) reads as empty.
     */
    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}

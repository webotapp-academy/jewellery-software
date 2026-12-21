<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Crm\Actions\AdjustLoyaltyPoints;
use App\Modules\Crm\Http\Requests\AdjustLoyaltyRequest;
use App\Modules\Crm\Models\Customer;
use Illuminate\Http\RedirectResponse;

class LoyaltyController extends Controller
{
    public function store(Customer $customer, AdjustLoyaltyRequest $request, AdjustLoyaltyPoints $adjustLoyaltyPoints): RedirectResponse
    {
        $adjustLoyaltyPoints->handle($customer, $request->validated());

        return back()->with('success', 'Loyalty points updated.');
    }
}

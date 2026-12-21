<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Modules\Core\Http\Controllers\Controller;
use App\Modules\Workshop\Actions\ChangeCustomOrderStatus;
use App\Modules\Workshop\Actions\CreateCustomOrder;
use App\Modules\Workshop\Actions\DeleteCustomOrder;
use App\Modules\Workshop\Http\Requests\StoreCustomOrderRequest;
use App\Modules\Workshop\Http\Requests\UpdateCustomOrderStatusRequest;
use App\Modules\Workshop\Models\CustomOrder;
use Illuminate\Http\RedirectResponse;

class CustomOrderController extends Controller
{
    public function store(StoreCustomOrderRequest $request, CreateCustomOrder $createOrder): RedirectResponse
    {
        $order = $createOrder->handle($request->validated());

        return back()->with('success', "Custom order {$order->order_no} created.");
    }

    public function updateStatus(CustomOrder $order, UpdateCustomOrderStatusRequest $request, ChangeCustomOrderStatus $changeStatus): RedirectResponse
    {
        $order = $changeStatus->handle($order, $request->validated('status'));

        return back()->with('success', "Custom order {$order->order_no} updated.");
    }

    public function destroy(CustomOrder $order, DeleteCustomOrder $deleteOrder): RedirectResponse
    {
        $deleteOrder->handle($order);

        return back()->with('success', "Custom order {$order->order_no} deleted.");
    }
}

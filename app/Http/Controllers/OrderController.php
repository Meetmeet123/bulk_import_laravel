<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /**
     * Return a paginated listing of orders.
     */
    public function index(Request $request)
    {
        $perPage = (int) $request->integer('per_page', 50);
        $perPage = max(1, min($perPage, 500));

        $query = Order::query()->orderByDesc('id');

        if ($orderId = $request->input('order_id')) {
            $query->where('order_id', $orderId);
        }

        if ($region = $request->input('region')) {
            $query->where('region', $region);
        }

        if ($country = $request->input('country')) {
            $query->where('country', $country);
        }

        return OrderResource::collection($query->paginate($perPage));
    }

    /**
     * Store a newly created order.
     */
    public function store(StoreOrderRequest $request): OrderResource
    {
        $order = Order::create($request->validated());

        return new OrderResource($order);
    }

    /**
     * Display the specified order.
     */
    public function show(Order $order): OrderResource
    {
        return new OrderResource($order);
    }

    /**
     * Update the specified order.
     */
    public function update(UpdateOrderRequest $request, Order $order): OrderResource
    {
        $order->update($request->validated());

        return new OrderResource($order);
    }

    /**
     * Remove the specified order.
     */
    public function destroy(Order $order)
    {
        $order->delete();

        return response()->noContent();
    }
}

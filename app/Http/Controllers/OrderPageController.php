<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class OrderPageController extends Controller
{
    /**
     * Columns the DataTable is allowed to order/filter on.
     *
     * @var array<int, string>
     */
    private const ALLOWED_COLUMNS = [
        'order_id',
        'region',
        'country',
        'item_type',
        'sales_channel',
        'order_priority',
        'order_date',
        'ship_date',
        'units_sold',
        'unit_price',
        'total_revenue',
        'total_cost',
        'total_profit',
    ];

    /**
     * Render the orders dashboard.
     */
    public function index(): View
    {
        $ordersReady = $this->hasOrdersTable();
        $orderCount = 0;

        if ($ordersReady) {
            try {
                $orderCount = Order::count();
            } catch (Throwable) {
                $ordersReady = false;
            }
        }

        return view('orders.index', [
            'orderCount' => $orderCount,
            'ordersReady' => $ordersReady,
        ]);
    }

    /**
     * Return a server-side paginated payload for DataTables.
     */
    public function data(Request $request): JsonResponse
    {
        if (!$this->hasOrdersTable()) {
            return $this->emptyDataTableResponse($request, 'Orders table is missing. Run the migrations to start importing data.');
        }

        $baseQuery = Order::query();

        if ($orderId = $this->cleanInput($request->input('order_id'))) {
            $baseQuery->where('order_id', $orderId);
        }

        if ($region = $this->cleanInput($request->input('region'))) {
            $baseQuery->where('region', 'like', '%' . $region . '%');
        }

        if ($country = $this->cleanInput($request->input('country'))) {
            $baseQuery->where('country', 'like', '%' . $country . '%');
        }

        if (($search = $this->cleanInput($request->input('search.value'))) !== null) {
            $baseQuery->where(function ($query) use ($search) {
                $query->where('order_id', 'like', "%{$search}%")
                    ->orWhere('region', 'like', "%{$search}%")
                    ->orWhere('country', 'like', "%{$search}%")
                    ->orWhere('item_type', 'like', "%{$search}%")
                    ->orWhere('sales_channel', 'like', "%{$search}%")
                    ->orWhere('order_priority', 'like', "%{$search}%");
            });
        }

        try {
            $recordsTotal = Order::count();
            $recordsFiltered = (clone $baseQuery)->count();
        } catch (Throwable) {
            return $this->emptyDataTableResponse($request, 'Unable to query the orders table. Please verify your database connection.');
        }

        $orderConfig = $this->resolveOrderColumn($request);

        $dataQuery = clone $baseQuery;
        $dataQuery->orderBy($orderConfig['column'], $orderConfig['direction']);

        if ($orderConfig['column'] !== 'order_id') {
            $dataQuery->orderByDesc('order_id');
        }

        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 25);

        if ($length === -1) {
            $length = $recordsFiltered > 0 ? $recordsFiltered : $recordsTotal;
        } elseif ($length < 1) {
            $length = 25;
        }

        $length = min($length, 500);

        try {
            $orders = $dataQuery
                ->skip($start)
                ->take($length)
                ->get()
                ->map(function (Order $order) {
                    return [
                        'order_id' => $order->order_id,
                        'region' => $order->region,
                        'country' => $order->country,
                        'item_type' => $order->item_type,
                        'sales_channel' => $order->sales_channel,
                        'order_priority' => $order->order_priority,
                        'order_date' => $order->order_date?->toDateString(),
                        'ship_date' => $order->ship_date?->toDateString(),
                        'units_sold' => is_null($order->units_sold) ? null : (int) $order->units_sold,
                        'unit_price' => $this->toFloat($order->unit_price),
                        'total_revenue' => $this->toFloat($order->total_revenue),
                        'total_cost' => $this->toFloat($order->total_cost),
                        'total_profit' => $this->toFloat($order->total_profit),
                    ];
                })
                ->values();
        } catch (Throwable) {
            return $this->emptyDataTableResponse($request, 'Unable to load orders. Validate that your database has been seeded.');
        }

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $orders,
        ]);
    }

    /**
     * Resolve the column + direction requested by DataTables, falling back to safe defaults.
     *
     * @return array{column: string, direction: string}
     */
    private function resolveOrderColumn(Request $request): array
    {
        $columns = $request->input('columns', []);
        $index = (int) $request->input('order.0.column', 0);
        $candidate = $columns[$index]['data'] ?? self::ALLOWED_COLUMNS[0];

        if (!in_array($candidate, self::ALLOWED_COLUMNS, true)) {
            $candidate = self::ALLOWED_COLUMNS[0];
        }

        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [
            'column' => $candidate,
            'direction' => $direction,
        ];
    }

    private function cleanInput(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function toFloat(mixed $value): float
    {
        return round((float) $value, 2);
    }

    private function hasOrdersTable(): bool
    {
        try {
            return Schema::hasTable('orders');
        } catch (Throwable) {
            return false;
        }
    }

    private function emptyDataTableResponse(Request $request, string $message): JsonResponse
    {
        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => $message,
        ]);
    }
}

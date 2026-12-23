<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListOrders implements Tool
{
    private const LIMIT = 20;

    public function __construct(private Vendor $vendor) {}

    public function description(): Stringable|string
    {
        return "List the shop's orders, newest first, with order number, status, customer, items and total. Use scope 'open' for orders still in progress (default) or 'today' for all of today's orders.";
    }

    public function handle(Request $request): Stringable|string
    {
        $scope = $request->validate(['scope' => ['nullable', 'in:open,today']])['scope'] ?? 'open';

        $orders = Order::query()
            ->with('items')
            ->where('vendor_id', $this->vendor->id)
            ->when($scope === 'open', fn ($query) => $query->whereIn('status', OrderStatus::open()))
            ->when($scope === 'today', fn ($query) => $query->where('placed_at', '>=', now()->startOfDay()))
            ->latest('placed_at')
            ->limit(self::LIMIT)
            ->get();

        if ($orders->isEmpty()) {
            return $scope === 'open' ? 'There are no open orders.' : 'There are no orders today.';
        }

        return json_encode($orders->map(fn (Order $order): array => [
            'order_number' => $order->order_number,
            'status' => $order->status->value,
            'customer' => $order->customer_name,
            'fulfilment' => $order->fulfilment->value,
            'delivery_address' => $order->delivery_address,
            'items' => $order->items->map(fn (OrderItem $item): string => "{$item->quantity} x {$item->name}")->all(),
            'total_rupees' => $order->total_paise / 100,
            'placed_at' => $order->placed_at->timezone((string) config('smartbiz.default_timezone'))->format('d M, h:i A'),
        ])->all());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()->enum(['open', 'today']),
        ];
    }
}

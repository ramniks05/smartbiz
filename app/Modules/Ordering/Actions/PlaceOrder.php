<?php

namespace App\Modules\Ordering\Actions;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Enums\PaymentMethod;
use App\Modules\Ordering\Jobs\NotifyOrderPlaced;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\ShopOrderSettings;
use App\Modules\Shared\Support\Money;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a customer's selection into an order. Names and prices always come
 * from the shop's current menu, never from the submitted form.
 */
class PlaceOrder
{
    public function __construct(private TenantContext $tenantContext) {}

    /**
     * @param  array{
     *     quantities: array<int|string, int>,
     *     fulfilment: Fulfilment,
     *     customer_name: string,
     *     delivery_address?: ?string,
     *     notes?: ?string,
     * }  $data
     *
     * @throws ValidationException
     */
    public function handle(Customer $customer, array $data): Order
    {
        $vendor = $customer->vendor;

        $order = $this->tenantContext->run($vendor, function () use ($vendor, $customer, $data): Order {
            $settings = new ShopOrderSettings($vendor);

            if (! $vendor->isActive() || ! $vendor->is_accepting_orders) {
                throw ValidationException::withMessages(['order' => "{$vendor->business_name} is not taking orders right now."]);
            }

            if (! in_array($data['fulfilment'], $settings->fulfilmentOptions(), true)) {
                throw ValidationException::withMessages(['fulfilment' => 'This option is not available for this shop.']);
            }

            $deliveryAddress = trim((string) ($data['delivery_address'] ?? ''));

            if ($data['fulfilment'] === Fulfilment::Delivery && $deliveryAddress === '') {
                throw ValidationException::withMessages(['delivery_address' => 'Please enter the delivery address.']);
            }

            $lines = $this->orderLines($vendor, $data['quantities']);
            $subtotalPaise = array_sum(array_column($lines, 'line_total_paise'));

            if ($subtotalPaise < $settings->minimumOrderPaise()) {
                throw ValidationException::withMessages(['order' => 'Minimum order amount is '.Money::format($settings->minimumOrderPaise()).'.']);
            }

            $deliveryFeePaise = $data['fulfilment'] === Fulfilment::Delivery ? $settings->deliveryFeePaise() : 0;

            return DB::transaction(function () use ($vendor, $customer, $data, $lines, $subtotalPaise, $deliveryFeePaise, $deliveryAddress): Order {
                Vendor::query()->whereKey($vendor->id)->lockForUpdate()->first();

                $order = Order::create([
                    'customer_id' => $customer->id,
                    'order_number' => (int) Order::query()->max('order_number') + 1,
                    'status' => OrderStatus::Placed,
                    'fulfilment' => $data['fulfilment'],
                    'payment_method' => PaymentMethod::CashOnDelivery,
                    'customer_name' => trim($data['customer_name']),
                    'customer_phone_number' => $customer->phone_number,
                    'delivery_address' => $data['fulfilment'] === Fulfilment::Delivery ? $deliveryAddress : null,
                    'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                    'subtotal_paise' => $subtotalPaise,
                    'delivery_fee_paise' => $deliveryFeePaise,
                    'total_paise' => $subtotalPaise + $deliveryFeePaise,
                    'placed_at' => now(),
                ]);

                $order->items()->createMany($lines);

                $customer->update([
                    'name' => $order->customer_name,
                    'last_delivery_address' => $order->delivery_address ?? $customer->last_delivery_address,
                ]);

                return $order;
            });
        });

        NotifyOrderPlaced::dispatch($order);

        return $order;
    }

    /**
     * @param  array<int|string, int>  $quantities  Product ID => quantity.
     * @return list<array{vendor_id: int, product_id: int, name: string, unit_price_paise: int, quantity: int, line_total_paise: int}>
     */
    private function orderLines(Vendor $vendor, array $quantities): array
    {
        $quantities = array_filter(
            array_map('intval', $quantities),
            fn (int $quantity): bool => $quantity > 0,
        );

        if ($quantities === []) {
            throw ValidationException::withMessages(['quantities' => 'Please select at least one item.']);
        }

        if (max($quantities) > ShopOrderSettings::MAX_QUANTITY_PER_ITEM) {
            throw ValidationException::withMessages(['quantities' => 'You can order up to '.ShopOrderSettings::MAX_QUANTITY_PER_ITEM.' of each item.']);
        }

        $products = Product::query()
            ->where('vendor_id', $vendor->id)
            ->where('status', ProductStatus::Active)
            ->whereIn('id', array_keys($quantities))
            ->get()
            ->keyBy('id');

        if ($products->count() !== count($quantities)) {
            throw ValidationException::withMessages(['quantities' => 'Some items are no longer available. Please refresh the menu.']);
        }

        $lines = [];

        foreach ($quantities as $productId => $quantity) {
            $product = $products[$productId];

            $lines[] = [
                'vendor_id' => $vendor->id,
                'product_id' => $product->id,
                'name' => $product->name,
                'unit_price_paise' => $product->price_paise,
                'quantity' => $quantity,
                'line_total_paise' => $product->price_paise * $quantity,
            ];
        }

        return $lines;
    }
}

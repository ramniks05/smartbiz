<?php

namespace App\Modules\Ordering\Actions;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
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
 * from the shop's current catalogue, never from the submitted form.
 */
class PlaceOrder
{
    public function __construct(private TenantContext $tenantContext) {}

    /**
     * @param  array{
     *     lines?: list<array{product_id: int, variant_id?: ?int, quantity: int}>,
     *     quantities?: array<int|string, int>,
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

            $lines = $this->orderLines($vendor, $this->requestedLines($data));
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
     * @param  array<string, mixed>  $data
     * @return list<array{product_id: int, variant_id: ?int, quantity: int}>
     */
    private function requestedLines(array $data): array
    {
        if (isset($data['lines'])) {
            return array_values(array_map(fn (array $line): array => [
                'product_id' => (int) $line['product_id'],
                'variant_id' => isset($line['variant_id']) ? (int) $line['variant_id'] : null,
                'quantity' => (int) $line['quantity'],
            ], $data['lines']));
        }

        $lines = [];

        foreach ($data['quantities'] ?? [] as $productId => $quantity) {
            $lines[] = [
                'product_id' => (int) $productId,
                'variant_id' => null,
                'quantity' => (int) $quantity,
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array{product_id: int, variant_id: ?int, quantity: int}>  $requestedLines
     * @return list<array{vendor_id: int, product_id: int, product_variant_id: ?int, name: string, unit_price_paise: int, quantity: int, line_total_paise: int}>
     */
    private function orderLines(Vendor $vendor, array $requestedLines): array
    {
        $requestedLines = array_values(array_filter(
            $requestedLines,
            fn (array $line): bool => $line['quantity'] > 0,
        ));

        if ($requestedLines === []) {
            throw ValidationException::withMessages(['quantities' => 'Please select at least one item.']);
        }

        if (max(array_column($requestedLines, 'quantity')) > ShopOrderSettings::MAX_QUANTITY_PER_ITEM) {
            throw ValidationException::withMessages(['quantities' => 'You can order up to '.ShopOrderSettings::MAX_QUANTITY_PER_ITEM.' of each item.']);
        }

        $productIds = array_values(array_unique(array_column($requestedLines, 'product_id')));
        $products = Product::query()
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->where('vendor_id', $vendor->id)
            ->where('status', ProductStatus::Active)
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages(['quantities' => 'Some items are no longer available. Please refresh the menu.']);
        }

        $lines = [];

        foreach ($requestedLines as $requested) {
            $product = $products[$requested['product_id']];
            $variant = $this->variantFor($product, $requested['variant_id']);
            $unitPricePaise = $variant?->price_paise ?? $product->price_paise;

            $lines[] = [
                'vendor_id' => $vendor->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'name' => $variant === null ? $product->name : "{$product->name} ({$variant->name})",
                'unit_price_paise' => $unitPricePaise,
                'quantity' => $requested['quantity'],
                'line_total_paise' => $unitPricePaise * $requested['quantity'],
            ];
        }

        return $lines;
    }

    private function variantFor(Product $product, ?int $variantId): ?ProductVariant
    {
        $variants = $product->variants;

        if ($variants->isEmpty()) {
            if ($variantId !== null) {
                throw ValidationException::withMessages(['quantities' => 'Some items are no longer available. Please refresh the menu.']);
            }

            return null;
        }

        if ($variantId === null) {
            throw ValidationException::withMessages(['quantities' => 'Please choose a size for '.$product->name.'.']);
        }

        $variant = $variants->firstWhere('id', $variantId);

        if ($variant === null) {
            throw ValidationException::withMessages(['quantities' => 'Some items are no longer available. Please refresh the menu.']);
        }

        return $variant;
    }
}

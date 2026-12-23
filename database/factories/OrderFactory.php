<?php

namespace Database\Factories;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Enums\PaymentMethod;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state. Pass the customer with `for($customer)`
     * so the order belongs to the customer's shop.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'vendor_id' => fn (array $attributes): int => Customer::withoutGlobalScopes()->findOrFail($attributes['customer_id'])->vendor_id,
            'order_number' => fn (array $attributes): int => (int) Order::withoutGlobalScopes()->where('vendor_id', $attributes['vendor_id'])->max('order_number') + 1,
            'status' => OrderStatus::Placed,
            'fulfilment' => Fulfilment::Pickup,
            'payment_method' => PaymentMethod::CashOnDelivery,
            'customer_name' => fake()->firstName(),
            'customer_phone_number' => fn (array $attributes): string => Customer::withoutGlobalScopes()->findOrFail($attributes['customer_id'])->phone_number,
            'subtotal_paise' => 20000,
            'delivery_fee_paise' => 0,
            'total_paise' => 20000,
            'placed_at' => now(),
        ];
    }

    public function status(OrderStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}

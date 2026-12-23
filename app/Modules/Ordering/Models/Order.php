<?php

namespace App\Modules\Ordering\Models;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Enums\PaymentMethod;
use App\Modules\Tenancy\BelongsToVendor;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's order. `order_number` counts up per shop and is what owners
 * and customers refer to ("order 12"). Amounts are in paise.
 */
#[Fillable([
    'vendor_id',
    'customer_id',
    'order_number',
    'status',
    'fulfilment',
    'payment_method',
    'customer_name',
    'customer_phone_number',
    'delivery_address',
    'notes',
    'subtotal_paise',
    'delivery_fee_paise',
    'total_paise',
    'placed_at',
    'status_changed_at',
])]
#[UseFactory(OrderFactory::class)]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_number' => 'integer',
            'status' => OrderStatus::class,
            'fulfilment' => Fulfilment::class,
            'payment_method' => PaymentMethod::class,
            'subtotal_paise' => 'integer',
            'delivery_fee_paise' => 'integer',
            'total_paise' => 'integer',
            'placed_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }
}

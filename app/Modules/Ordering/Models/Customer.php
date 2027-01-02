<?php

namespace App\Modules\Ordering\Models;

use App\Modules\Shared\Support\PhoneNumber;
use App\Modules\Tenancy\BelongsToVendor;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who contacted a shop as a buyer, identified by the WhatsApp number
 * they wrote from. A person ordering from two shops is two customers.
 */
#[Fillable(['vendor_id', 'phone_number', 'name', 'preferred_language', 'last_delivery_address', 'last_message_at', 'order_link_sent_at'])]
#[UseFactory(CustomerFactory::class)]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'preferred_language' => 'hi',
    ];

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function phoneNumber(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => PhoneNumber::normalize($value),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'order_link_sent_at' => 'datetime',
        ];
    }
}

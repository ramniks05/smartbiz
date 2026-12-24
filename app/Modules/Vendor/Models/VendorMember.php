<?php

namespace App\Modules\Vendor\Models;

use App\Models\User;
use App\Modules\Shared\Support\PhoneNumber;
use App\Modules\Tenancy\BelongsToVendor;
use App\Modules\Vendor\Enums\VendorMemberRole;
use Database\Factories\VendorMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person who works for a vendor (owner, staff, delivery), identified on
 * WhatsApp by their verified phone number.
 */
#[Fillable(['vendor_id', 'user_id', 'name', 'phone_number', 'role', 'permissions', 'verified_at', 'is_active'])]
#[UseFactory(VendorMemberFactory::class)]
class VendorMember extends Model
{
    /** @use HasFactory<VendorMemberFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Active, verified owners and staff: the people who receive and run orders.
     */
    #[Scope]
    protected function handlesOrders(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereNotNull('verified_at')
            ->whereIn('role', [VendorMemberRole::Owner, VendorMemberRole::Staff]);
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
            'role' => VendorMemberRole::class,
            'permissions' => 'array',
            'verified_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}

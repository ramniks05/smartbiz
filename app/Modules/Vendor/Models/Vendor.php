<?php

namespace App\Modules\Vendor\Models;

use App\Modules\BusinessTemplate\Models\BusinessType;
use App\Modules\Vendor\Enums\VendorStatus;
use App\Modules\Vendor\Services\ShopCodeGenerator;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'business_name',
    'business_type_id',
    'template_version',
    'owner_name',
    'contact_phone',
    'email',
    'address',
    'city',
    'state',
    'pincode',
    'timezone',
    'currency',
    'status',
    'is_accepting_orders',
    'settings',
    'activated_at',
])]
#[UseFactory(VendorFactory::class)]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'settings' => '{}',
    ];

    protected static function booted(): void
    {
        static::creating(function (Vendor $vendor): void {
            $vendor->shop_code ??= app(ShopCodeGenerator::class)->next();
        });
    }

    /**
     * @return BelongsTo<BusinessType, $this>
     */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /**
     * @return HasMany<VendorMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(VendorMember::class);
    }

    /**
     * @return HasMany<VendorChannel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(VendorChannel::class);
    }

    /**
     * @return HasMany<VendorOperatingHour, $this>
     */
    public function operatingHours(): HasMany
    {
        return $this->hasMany(VendorOperatingHour::class);
    }

    /**
     * @return HasMany<VendorClosure, $this>
     */
    public function closures(): HasMany
    {
        return $this->hasMany(VendorClosure::class);
    }

    public function isActive(): bool
    {
        return $this->status === VendorStatus::Active;
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', VendorStatus::Active);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_version' => 'integer',
            'status' => VendorStatus::class,
            'is_accepting_orders' => 'boolean',
            'settings' => 'array',
            'activated_at' => 'datetime',
        ];
    }
}

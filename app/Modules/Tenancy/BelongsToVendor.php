<?php

namespace App\Modules\Tenancy;

use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as vendor-owned: reads are scoped to the active tenant and
 * writes can never cross into another vendor.
 *
 * @mixin Model
 */
trait BelongsToVendor
{
    public static function bootBelongsToVendor(): void
    {
        static::addGlobalScope(new VendorScope);

        static::creating(function (Model $model): void {
            $activeVendorId = app(TenantContext::class)->id();

            if ($model->getAttribute('vendor_id') === null) {
                if ($activeVendorId === null) {
                    throw TenantViolationException::missingVendor($model::class);
                }

                $model->setAttribute('vendor_id', $activeVendorId);

                return;
            }

            if ($activeVendorId !== null && (int) $model->getAttribute('vendor_id') !== $activeVendorId) {
                throw TenantViolationException::vendorMismatch($model::class, $activeVendorId, (int) $model->getAttribute('vendor_id'));
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('vendor_id')) {
                throw TenantViolationException::vendorChange($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}

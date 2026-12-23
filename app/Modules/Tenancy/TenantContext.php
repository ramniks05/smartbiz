<?php

namespace App\Modules\Tenancy;

use App\Modules\Vendor\Models\Vendor;
use Closure;
use Illuminate\Support\Facades\Context;

/**
 * Holds the vendor (tenant) for the current request, command or job.
 *
 * The vendor ID is stored as hidden Laravel context, so it propagates to
 * queued jobs automatically without appearing in logs.
 */
final class TenantContext
{
    private const KEY = 'tenant.vendor_id';

    public function set(Vendor|int $vendor): void
    {
        Context::addHidden(self::KEY, $vendor instanceof Vendor ? $vendor->getKey() : $vendor);
    }

    public function forget(): void
    {
        Context::forgetHidden(self::KEY);
    }

    public function id(): ?int
    {
        $vendorId = Context::getHidden(self::KEY);

        return $vendorId === null ? null : (int) $vendorId;
    }

    public function has(): bool
    {
        return $this->id() !== null;
    }

    /**
     * Run the callback scoped to the given vendor, restoring the previous tenant afterwards.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function run(Vendor|int $vendor, Closure $callback): mixed
    {
        $previousVendorId = $this->id();

        $this->set($vendor);

        try {
            return $callback();
        } finally {
            $previousVendorId === null ? $this->forget() : $this->set($previousVendorId);
        }
    }
}

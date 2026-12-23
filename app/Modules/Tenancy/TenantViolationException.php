<?php

namespace App\Modules\Tenancy;

use LogicException;

class TenantViolationException extends LogicException
{
    public static function missingVendor(string $model): self
    {
        return new self("Cannot create [{$model}] without a vendor or an active tenant context.");
    }

    public static function vendorMismatch(string $model, int $expectedVendorId, int $givenVendorId): self
    {
        return new self("Cannot write [{$model}] for vendor [{$givenVendorId}] while tenant [{$expectedVendorId}] is active.");
    }

    public static function vendorChange(string $model): self
    {
        return new self("The vendor of an existing [{$model}] cannot be changed.");
    }
}

<?php

namespace App\Modules\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts vendor-owned models to the active tenant. Without an active
 * tenant (platform admin, console, system jobs) queries are not filtered.
 */
class VendorScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $vendorId = app(TenantContext::class)->id();

        if ($vendorId !== null) {
            $builder->where($model->qualifyColumn('vendor_id'), $vendorId);
        }
    }
}

<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;

/**
 * Finds a vendor's menu section by name, ignoring case, or adds it after
 * the existing sections.
 */
class FindOrCreateCategory
{
    public function __construct(private TenantContext $tenantContext) {}

    public function handle(Vendor $vendor, string $name): CatalogCategory
    {
        $name = trim($name);

        return $this->tenantContext->run($vendor, function () use ($vendor, $name): CatalogCategory {
            $existing = CatalogCategory::query()
                ->where('vendor_id', $vendor->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();

            return $existing ?? CatalogCategory::create([
                'name' => $name,
                'sort_order' => (int) CatalogCategory::query()->where('vendor_id', $vendor->id)->max('sort_order') + 1,
            ]);
        });
    }
}

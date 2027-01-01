<?php

namespace App\Modules\Assistant\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds this shop's dishes whose names match what the member typed.
 */
class DishPhotoLookup
{
    /**
     * @return Collection<int, Product>
     */
    public function matches(Vendor $vendor, string $name): Collection
    {
        $needle = mb_strtolower(trim($name));

        if ($needle === '') {
            return new Collection;
        }

        $exact = Product::query()
            ->where('vendor_id', $vendor->id)
            ->whereRaw('LOWER(name) = ?', [$needle])
            ->orderBy('name')
            ->get();

        if ($exact->isNotEmpty()) {
            return $exact;
        }

        return Product::query()
            ->where('vendor_id', $vendor->id)
            ->whereRaw('LOWER(name) LIKE ?', ['%'.$needle.'%'])
            ->orderBy('name')
            ->limit(5)
            ->get();
    }
}

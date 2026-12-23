<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Tenancy\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A portion or size of a product (Regular / Large) with its own full price in paise.
 */
#[Fillable(['vendor_id', 'product_id', 'name', 'price_paise', 'is_default', 'sort_order', 'is_active'])]
class ProductVariant extends Model
{
    use BelongsToVendor;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_paise' => 'integer',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}

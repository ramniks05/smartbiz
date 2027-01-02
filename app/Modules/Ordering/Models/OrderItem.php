<?php

namespace App\Modules\Ordering\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Tenancy\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of an order. Name and price are copied from the product when the
 * order is placed, so later menu changes do not alter past orders.
 */
#[Fillable(['vendor_id', 'order_id', 'product_id', 'product_variant_id', 'name', 'unit_price_paise', 'quantity', 'line_total_paise'])]
class OrderItem extends Model
{
    use BelongsToVendor;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price_paise' => 'integer',
            'product_variant_id' => 'integer',
            'quantity' => 'integer',
            'line_total_paise' => 'integer',
        ];
    }
}

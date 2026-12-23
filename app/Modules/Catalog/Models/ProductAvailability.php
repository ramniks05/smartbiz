<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\AvailabilityStatus;
use App\Modules\Tenancy\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether a product can be ordered on a given date, and how many.
 */
#[Fillable(['vendor_id', 'product_id', 'available_on', 'starts_at', 'ends_at', 'quantity_limit', 'status'])]
class ProductAvailability extends Model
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
            'available_on' => 'date',
            'quantity_limit' => 'integer',
            'status' => AvailabilityStatus::class,
        ];
    }
}

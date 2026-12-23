<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Tenancy\BelongsToVendor;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sellable item (a dish, a cake, a grocery item...). Category-specific
 * details live in `properties`, validated by the vendor's business template.
 * Prices are stored in paise.
 */
#[Fillable([
    'vendor_id',
    'catalog_category_id',
    'name',
    'description',
    'price_paise',
    'status',
    'properties',
    'image_path',
    'sort_order',
])]
#[UseFactory(ProductFactory::class)]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'properties' => '{}',
    ];

    /**
     * @return BelongsTo<CatalogCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'catalog_category_id');
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @return HasMany<ProductAddon, $this>
     */
    public function addons(): HasMany
    {
        return $this->hasMany(ProductAddon::class);
    }

    /**
     * @return HasMany<ProductAvailability, $this>
     */
    public function availabilities(): HasMany
    {
        return $this->hasMany(ProductAvailability::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_paise' => 'integer',
            'status' => ProductStatus::class,
            'properties' => 'array',
            'sort_order' => 'integer',
        ];
    }
}

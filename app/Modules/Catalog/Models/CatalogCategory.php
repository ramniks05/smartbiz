<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Tenancy\BelongsToVendor;
use Database\Factories\CatalogCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['vendor_id', 'name', 'sort_order', 'is_active'])]
#[UseFactory(CatalogCategoryFactory::class)]
class CatalogCategory extends Model
{
    /** @use HasFactory<CatalogCategoryFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}

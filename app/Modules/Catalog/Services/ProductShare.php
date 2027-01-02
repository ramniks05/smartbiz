<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Shared\Support\Money;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\Vendor\Services\ShopProfile;

/**
 * Builds the public product link and the text a shop or customer forwards.
 */
class ProductShare
{
    public function __construct(
        private StorefrontLink $storefrontLink,
        private ShopCopy $shopCopy,
        private ShopProfile $shopProfile,
    ) {}

    public function url(Vendor $vendor, Product $product): string
    {
        return $this->storefrontLink->publicProduct($vendor, $product);
    }

    public function text(Vendor $vendor, Product $product): string
    {
        $copy = $this->shopCopy->forVendor($vendor);
        $product->loadMissing(['variants' => fn ($query) => $query->where('is_active', true)]);
        $price = $product->variants->min('price_paise') ?? $product->price_paise;

        return implode("\n", array_filter([
            "{$copy['emoji']} *{$product->name}*",
            Money::format((int) $price),
            $vendor->business_name,
            '',
            'Product: '.$this->url($vendor, $product),
            $copy['catalog'].': '.$this->storefrontLink->publicMenu($vendor),
            ...$this->shopProfile->shareLines($vendor),
        ], fn (?string $line): bool => $line !== null));
    }
}

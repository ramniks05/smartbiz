<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Catalog\Models\Product;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListMenu implements Tool
{
    public function __construct(private Vendor $vendor) {}

    public function description(): Stringable|string
    {
        return 'List every product (dish) of the shop with its id, menu section, price in rupees and status (active = on the menu, draft = hidden, archived = removed). Call this before changing a product so you have its id.';
    }

    public function handle(Request $request): Stringable|string
    {
        $products = Product::query()
            ->with('category:id,name')
            ->where('vendor_id', $this->vendor->id)
            ->inMenuOrder()
            ->get(['id', 'catalog_category_id', 'name', 'price_paise', 'status', 'image_path', 'properties']);

        if ($products->isEmpty()) {
            return 'The shop has no products yet.';
        }

        return json_encode($products->map(fn (Product $product): array => [
            'id' => $product->id,
            'section' => $product->category?->name,
            'name' => $product->name,
            'price_rupees' => $product->price_paise / 100,
            'status' => $product->status->value,
            'has_photo' => filled($product->image_path),
            'kind' => $product->isService() ? 'service' : 'product',
        ])->all(), JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}

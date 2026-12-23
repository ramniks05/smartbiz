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
        return 'List every product (dish) of the shop with its id, price in rupees and status (active = on the menu, draft = hidden, archived = removed). Call this before changing a product so you have its id.';
    }

    public function handle(Request $request): Stringable|string
    {
        $products = Product::query()
            ->where('vendor_id', $this->vendor->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'price_paise', 'status']);

        if ($products->isEmpty()) {
            return 'The shop has no products yet.';
        }

        return json_encode($products->map(fn (Product $product): array => [
            'id' => $product->id,
            'name' => $product->name,
            'price_rupees' => $product->price_paise / 100,
            'status' => $product->status->value,
        ])->all());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}

<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductShare;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ShareProduct implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private ProductShare $productShare,
    ) {}

    public function description(): Stringable|string
    {
        return 'Build the share text for one product, including the product page, catalogue link, and the shop Facebook and Instagram links when they are saved. Use the product id from ListMenu. Return this text unchanged so the member can forward it.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
        ]);

        $product = Product::query()
            ->with(['variants' => fn ($query) => $query->where('is_active', true)])
            ->where('vendor_id', $this->vendor->id)
            ->where('status', ProductStatus::Active)
            ->find($validated['product_id']);

        if ($product === null) {
            return 'No live product with that id exists in this shop.';
        }

        return $this->productShare->text($this->vendor, $product);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->required(),
        ];
    }
}

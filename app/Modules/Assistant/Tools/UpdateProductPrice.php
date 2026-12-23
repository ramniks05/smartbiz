<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateProductPrice implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private AuditLogger $auditLogger,
    ) {}

    public function description(): Stringable|string
    {
        return 'Change the selling price of one product. Use the product id from ListMenu and the new price in rupees.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'price_rupees' => ['required', 'numeric', 'min:1', 'max:100000'],
        ]);

        $product = Product::query()->where('vendor_id', $this->vendor->id)->find($validated['product_id']);

        if ($product === null) {
            return 'No product with that id exists in this shop.';
        }

        $previousPricePaise = $product->price_paise;
        $product->update(['price_paise' => (int) round($validated['price_rupees'] * 100)]);

        $this->auditLogger->record('product.price_updated', $product, [
            'from_paise' => $previousPricePaise,
            'to_paise' => $product->price_paise,
            'via' => 'whatsapp_assistant',
        ], $this->member, $this->vendor->id);

        return "Price of {$product->name} changed from ₹".($previousPricePaise / 100).' to ₹'.($product->price_paise / 100).'.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->required(),
            'price_rupees' => $schema->number()->description('New price in Indian rupees, e.g. 90 or 89.50')->required(),
        ];
    }
}

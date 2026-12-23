<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SetProductStatus implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private AuditLogger $auditLogger,
    ) {}

    public function description(): Stringable|string
    {
        return 'Show a product on the menu (active) or hide it (draft), e.g. when a dish is sold out or back in stock.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'status' => ['required', Rule::in([ProductStatus::Active->value, ProductStatus::Draft->value])],
        ]);

        $product = Product::query()->where('vendor_id', $this->vendor->id)->find($validated['product_id']);

        if ($product === null) {
            return 'No product with that id exists in this shop.';
        }

        $previousStatus = $product->status;
        $product->update(['status' => ProductStatus::from($validated['status'])]);

        $this->auditLogger->record('product.status_updated', $product, [
            'from' => $previousStatus->value,
            'to' => $product->status->value,
            'via' => 'whatsapp_assistant',
        ], $this->member, $this->vendor->id);

        return $product->status === ProductStatus::Active
            ? "{$product->name} is now on the menu."
            : "{$product->name} is now hidden from the menu.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->required(),
            'status' => $schema->string()->enum([ProductStatus::Active->value, ProductStatus::Draft->value])->required(),
        ];
    }
}

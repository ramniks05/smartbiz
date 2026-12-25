<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\BusinessTemplate\Services\TemplateAttributeValidator;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;

/**
 * Creates a product for a vendor, validating its category-specific
 * properties against the vendor's business template.
 */
class CreateProduct
{
    public function __construct(
        private BusinessTemplateRegistry $registry,
        private TemplateAttributeValidator $attributeValidator,
        private TenantContext $tenantContext,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     price_paise: int,
     *     catalog_category_id?: ?int,
     *     description?: ?string,
     *     status?: ProductStatus,
     *     properties?: array<string, mixed>,
     *     sort_order?: int,
     * }  $data
     */
    public function handle(Vendor $vendor, array $data): Product
    {
        $properties = $this->attributeValidator->validateProductAttributes(
            $this->registry->forVendor($vendor),
            $data['properties'] ?? [],
        );

        return $this->tenantContext->run($vendor, fn (): Product => Product::create([
            'catalog_category_id' => $data['catalog_category_id'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_paise' => $data['price_paise'],
            'status' => $data['status'] ?? ProductStatus::Active,
            'properties' => $properties,
            'sort_order' => $data['sort_order'] ?? 0,
        ]));
    }
}

<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Audit\AuditLogger;
use App\Modules\BusinessTemplate\BusinessTemplateRegistry;
use App\Modules\BusinessTemplate\Data\TemplateField;
use App\Modules\BusinessTemplate\Enums\FieldType;
use App\Modules\BusinessTemplate\Templates\Boutique\BoutiqueTemplate;
use App\Modules\Catalog\Actions\CreateProduct;
use App\Modules\Catalog\Actions\FindOrCreateCategory;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\Product;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Adds a new item to the shop's menu. The category-specific details it asks
 * for (e.g. veg or non-veg for a cloud kitchen) come from the shop's template.
 */
class AddMenuItem implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private AuditLogger $auditLogger,
        private CreateProduct $createProduct,
        private BusinessTemplateRegistry $registry,
        private FindOrCreateCategory $findOrCreateCategory,
    ) {}

    public function description(): Stringable|string
    {
        return 'Add a new item to the menu with its name, price in rupees and menu section (e.g. Breakfast, Main Course, Thali). Reuse an existing section from ListMenu when one fits. Ask the member for any required detail they did not give instead of guessing.';
    }

    public function handle(Request $request): Stringable|string
    {
        try {
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'price_rupees' => ['required', 'numeric', 'min:1', 'max:100000'],
                'description' => ['nullable', 'string', 'max:1000'],
                'section' => ['nullable', 'string', 'max:100'],
            ]);

            $name = trim($validated['name']);

            $alreadyOnMenu = Product::query()
                ->where('vendor_id', $this->vendor->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->exists();

            if ($alreadyOnMenu) {
                return "{$name} is already on the menu. Use UpdateProductPrice or SetProductStatus to change it.";
            }

            $section = filled($validated['section'] ?? null) ? $this->findOrCreateCategory->handle($this->vendor, $validated['section']) : null;

            $product = $this->createProduct->handle($this->vendor, [
                'name' => $name,
                'catalog_category_id' => $section?->id,
                'description' => $validated['description'] ?? null,
                'price_paise' => (int) round($validated['price_rupees'] * 100),
                'properties' => $this->templateProperties($request, $section),
            ]);
        } catch (ValidationException $exception) {
            return 'The item was not added: '.implode(' ', $exception->validator->errors()->all());
        }

        $this->auditLogger->record('product.created', $product, [
            'price_paise' => $product->price_paise,
            'via' => 'whatsapp_assistant',
        ], $this->member, $this->vendor->id);

        return "{$product->name} added to the menu at ₹".($product->price_paise / 100).($section !== null ? " in {$section->name}" : '').'.';
    }

    public function schema(JsonSchema $schema): array
    {
        $fields = [
            'name' => $schema->string()->description('Name of the item as it should appear on the menu')->required(),
            'price_rupees' => $schema->number()->description('Selling price in Indian rupees, e.g. 120 or 89.50')->required(),
            'description' => $schema->string()->description('Optional short description'),
            'section' => $schema->string()->description('Menu section, e.g. Breakfast, Main Course, Thali'),
        ];

        foreach ($this->productFields() as $field) {
            $type = match ($field->type) {
                FieldType::Select => $schema->string()->enum($field->options),
                FieldType::Integer, FieldType::Money => $schema->integer(),
                FieldType::Boolean => $schema->boolean(),
                FieldType::Text, FieldType::Time => $schema->string(),
            };

            $fields[$field->key] = $type->description($field->label)->required($field->required);
        }

        return $fields;
    }

    /**
     * @return list<TemplateField>
     */
    private function productFields(): array
    {
        return $this->registry->forVendor($this->vendor)->productFields();
    }

    /**
     * @return array<string, mixed>
     */
    private function templateProperties(Request $request, ?CatalogCategory $section): array
    {
        $arguments = $request->all();
        $properties = [];

        foreach ($this->productFields() as $field) {
            if (isset($arguments[$field->key]) && $arguments[$field->key] !== '') {
                $properties[$field->key] = $arguments[$field->key];
            }
        }

        if ($this->isBoutiqueServicesSection($section) && ! isset($properties['kind'])) {
            $properties['kind'] = 'service';
        }

        return $properties;
    }

    private function isBoutiqueServicesSection(?CatalogCategory $section): bool
    {
        return $section !== null
            && $this->registry->forVendor($this->vendor)->code() === BoutiqueTemplate::CODE
            && mb_strtolower($section->name) === 'services';
    }
}

<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Support\Facades\DB;

/**
 * Adds a whole menu, section by section, keeping the given order. Safe to
 * run again: a dish already on the menu is not duplicated, and one that has
 * no section yet is moved into its section.
 */
class ImportMenu
{
    public function __construct(
        private FindOrCreateCategory $findOrCreateCategory,
        private CreateProduct $createProduct,
        private TenantContext $tenantContext,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<array{section: string, items: list<array{name: string, price_rupees: int|float, description?: ?string, properties?: array<string, mixed>}>}>  $sections
     * @return array{created: list<string>, sectioned: list<string>, unchanged: list<string>}
     */
    public function handle(Vendor $vendor, array $sections, ?VendorMember $member = null): array
    {
        $result = DB::transaction(function () use ($vendor, $sections): array {
            $result = ['created' => [], 'sectioned' => [], 'unchanged' => []];

            foreach ($sections as $section) {
                $category = $this->findOrCreateCategory->handle($vendor, $section['section']);

                foreach (array_values($section['items']) as $position => $item) {
                    $name = trim($item['name']);
                    $existing = $this->tenantContext->run($vendor, fn (): ?Product => Product::query()
                        ->where('vendor_id', $vendor->id)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                        ->first());

                    if ($existing === null) {
                        $this->createProduct->handle($vendor, [
                            'name' => $name,
                            'price_paise' => (int) round($item['price_rupees'] * 100),
                            'description' => $item['description'] ?? null,
                            'catalog_category_id' => $category->id,
                            'properties' => $item['properties'] ?? [],
                            'sort_order' => $position,
                        ]);
                        $result['created'][] = $name;
                    } elseif ($existing->catalog_category_id === null) {
                        $existing->update(['catalog_category_id' => $category->id, 'sort_order' => $position]);
                        $result['sectioned'][] = $name;
                    } else {
                        $result['unchanged'][] = $name;
                    }
                }
            }

            return $result;
        });

        $this->auditLogger->record('menu.imported', $vendor, [
            'sections' => count($sections),
            'created' => count($result['created']),
            'sectioned' => count($result['sectioned']),
        ], $member, $vendor->id);

        return $result;
    }
}

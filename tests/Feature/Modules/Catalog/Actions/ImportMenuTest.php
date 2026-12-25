<?php

namespace Tests\Feature\Modules\Catalog\Actions;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Catalog\Actions\ImportMenu;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImportMenuTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create(['shop_code' => 'DC1002']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function menu(): array
    {
        return [
            ['section' => 'Breakfast', 'items' => [
                ['name' => 'Veg Poha', 'price_rupees' => 120, 'properties' => ['food_preference' => 'veg']],
                ['name' => 'Bread Omelette', 'price_rupees' => 80, 'properties' => ['food_preference' => 'egg']],
            ]],
            ['section' => 'Thali', 'items' => [
                ['name' => 'Veg Thali', 'price_rupees' => 180, 'description' => 'Dal + Veg + 3 Roti', 'properties' => ['food_preference' => 'veg']],
            ]],
        ];
    }

    /**
     * @return list<string>
     */
    private function menuInOrder(): array
    {
        return app(TenantContext::class)->run($this->vendor, fn (): array => Product::query()
            ->with('category')
            ->inMenuOrder()
            ->get()
            ->map(fn (Product $product): string => "{$product->category?->name}: {$product->name}")
            ->all());
    }

    public function test_creates_sections_and_dishes_in_the_given_order(): void
    {
        $result = app(ImportMenu::class)->handle($this->vendor, $this->menu());

        $this->assertSame(['Veg Poha', 'Bread Omelette', 'Veg Thali'], $result['created']);
        $this->assertSame(['Breakfast: Veg Poha', 'Breakfast: Bread Omelette', 'Thali: Veg Thali'], $this->menuInOrder());
        $thali = Product::withoutGlobalScopes()->where('name', 'Veg Thali')->sole();
        $this->assertSame(18000, $thali->price_paise);
        $this->assertSame('Dal + Veg + 3 Roti', $thali->description);
        $this->assertSame(['food_preference' => 'veg'], $thali->properties);
        $this->assertSame(1, AuditLog::where('action', 'menu.imported')->count());
    }

    public function test_running_again_adds_nothing_twice_and_sections_existing_dishes(): void
    {
        app(TenantContext::class)->run($this->vendor, fn () => Product::factory()->for($this->vendor)->create(['name' => 'veg poha']));

        $first = app(ImportMenu::class)->handle($this->vendor, $this->menu());
        $second = app(ImportMenu::class)->handle($this->vendor, $this->menu());

        $this->assertSame(['Veg Poha'], $first['sectioned']);
        $this->assertSame([], $second['created']);
        $this->assertSame(3, Product::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->count());
        $this->assertSame(2, CatalogCategory::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->count());
    }

    public function test_adds_new_sections_after_existing_ones_and_reuses_them_ignoring_case(): void
    {
        app(TenantContext::class)->run($this->vendor, fn () => CatalogCategory::create(['name' => 'Beverages', 'sort_order' => 1]));

        app(ImportMenu::class)->handle($this->vendor, [
            ['section' => 'beverages', 'items' => [['name' => 'Lassi', 'price_rupees' => 60, 'properties' => ['food_preference' => 'veg']]]],
            ['section' => 'Desserts', 'items' => [['name' => 'Gulab Jamun', 'price_rupees' => 50, 'properties' => ['food_preference' => 'veg']]]],
        ]);

        $this->assertSame(['Beverages: Lassi', 'Desserts: Gulab Jamun'], $this->menuInOrder());
    }

    public function test_saves_nothing_when_a_dish_is_invalid(): void
    {
        $this->expectException(ValidationException::class);

        try {
            app(ImportMenu::class)->handle($this->vendor, [
                ['section' => 'Breakfast', 'items' => [
                    ['name' => 'Veg Poha', 'price_rupees' => 120, 'properties' => ['food_preference' => 'veg']],
                    ['name' => 'Mystery Dish', 'price_rupees' => 100],
                ]],
            ]);
        } finally {
            $this->assertSame(0, Product::withoutGlobalScopes()->count());
        }
    }

    public function test_the_command_imports_the_komals_kitchen_menu_and_supports_a_dry_run(): void
    {
        $this->artisan('menu:import', ['shop_code' => 'dc1002', 'file' => 'database/menus/komals-kitchen.json', '--dry-run' => true])
            ->expectsOutputToContain('[dry run]')
            ->assertSuccessful();
        $this->assertSame(0, Product::withoutGlobalScopes()->count());

        $this->artisan('menu:import', ['shop_code' => 'DC1002', 'file' => 'database/menus/komals-kitchen.json'])->assertSuccessful();

        $this->assertSame(45, Product::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->count());
        $this->assertSame(6, CatalogCategory::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->count());
    }

    public function test_the_command_rejects_an_unknown_shop_or_file(): void
    {
        $this->artisan('menu:import', ['shop_code' => 'DC9999', 'file' => 'database/menus/komals-kitchen.json'])->assertFailed();
        $this->artisan('menu:import', ['shop_code' => 'DC1002', 'file' => 'missing.json'])->assertFailed();
    }
}

<?php

namespace Tests\Feature\Modules\Assistant\Tools;

use App\Modules\Assistant\Tools\ListMenu;
use App\Modules\Assistant\Tools\SetAcceptingOrders;
use App\Modules\Assistant\Tools\SetProductStatus;
use App\Modules\Assistant\Tools\UpdateProductPrice;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class OwnerAssistantToolsTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorMember $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::factory()->create(['is_accepting_orders' => true]);
        $this->owner = VendorMember::factory()->for($this->vendor)->owner()->create();
        app(TenantContext::class)->set($this->vendor);
    }

    private function product(array $attributes = [], ?Vendor $vendor = null): Product
    {
        $vendor ??= $this->vendor;

        return app(TenantContext::class)->run($vendor, fn (): Product => Product::factory()->for($vendor)->create($attributes));
    }

    public function test_list_menu_returns_only_this_shops_products_with_rupee_prices(): void
    {
        $this->product(['name' => 'Rajma Chawal', 'price_paise' => 8050]);
        $this->product(['name' => 'Other Shop Dish'], Vendor::factory()->create());

        $menu = json_decode((string) app()->make(ListMenu::class, ['vendor' => $this->vendor])->handle(new Request), true);

        $this->assertCount(1, $menu);
        $this->assertSame('Rajma Chawal', $menu[0]['name']);
        $this->assertEquals(80.5, $menu[0]['price_rupees']);
    }

    public function test_update_product_price_changes_the_price_and_audits_the_member(): void
    {
        $product = $this->product(['name' => 'Rajma Chawal', 'price_paise' => 8000]);

        $result = app()->make(UpdateProductPrice::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['product_id' => $product->id, 'price_rupees' => 90]));

        $this->assertSame('Price of Rajma Chawal changed from ₹80 to ₹90.', (string) $result);
        $this->assertSame(9000, $product->fresh()->price_paise);
        $audit = AuditLog::where('action', 'product.price_updated')->sole();
        $this->assertTrue($audit->actor->is($this->owner));
        $this->assertEquals(['from_paise' => 8000, 'to_paise' => 9000, 'via' => 'whatsapp_assistant'], $audit->metadata);
    }

    public function test_update_product_price_cannot_touch_another_shops_product(): void
    {
        $otherProduct = $this->product(['price_paise' => 8000], Vendor::factory()->create());

        $result = app()->make(UpdateProductPrice::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['product_id' => $otherProduct->id, 'price_rupees' => 1]));

        $this->assertSame('No product with that id exists in this shop.', (string) $result);
        $this->assertSame(8000, Product::withoutGlobalScopes()->find($otherProduct->id)->price_paise);
    }

    public function test_set_product_status_hides_a_sold_out_dish(): void
    {
        $product = $this->product(['name' => 'Paneer Thali', 'status' => ProductStatus::Active]);

        $result = app()->make(SetProductStatus::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['product_id' => $product->id, 'status' => 'draft']));

        $this->assertSame('Paneer Thali is now hidden from the menu.', (string) $result);
        $this->assertSame(ProductStatus::Draft, $product->fresh()->status);
    }

    public function test_set_accepting_orders_pauses_new_orders(): void
    {
        $result = app()->make(SetAcceptingOrders::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['accepting_orders' => false]));

        $this->assertSame('New orders are now paused.', (string) $result);
        $this->assertFalse($this->vendor->fresh()->is_accepting_orders);
    }
}

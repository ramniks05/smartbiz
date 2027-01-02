<?php

namespace Tests\Feature\Modules\Assistant\Tools;

use App\Modules\Assistant\Tools\AddMenuItem;
use App\Modules\Assistant\Tools\ListMenu;
use App\Modules\Assistant\Tools\MessageCustomer;
use App\Modules\Assistant\Tools\SetAcceptingOrders;
use App\Modules\Assistant\Tools\SetProductStatus;
use App\Modules\Assistant\Tools\ShareProduct;
use App\Modules\Assistant\Tools\UpdateProductPrice;
use App\Modules\Assistant\Tools\UpdateShopProfile;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Http;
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

    public function test_add_menu_item_creates_an_active_product_with_template_details_and_audits_it(): void
    {
        $result = app()->make(AddMenuItem::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['name' => 'Chole Bhature', 'price_rupees' => 120, 'food_preference' => 'veg', 'spice_level' => 'medium']));

        $this->assertSame('Chole Bhature added to the menu at ₹120.', (string) $result);
        $product = Product::where('name', 'Chole Bhature')->sole();
        $this->assertSame(12000, $product->price_paise);
        $this->assertSame(ProductStatus::Active, $product->status);
        $this->assertEquals(['food_preference' => 'veg', 'spice_level' => 'medium'], $product->properties);
        $audit = AuditLog::where('action', 'product.created')->sole();
        $this->assertTrue($audit->actor->is($this->owner));
        $this->assertEquals(['price_paise' => 12000, 'via' => 'whatsapp_assistant'], $audit->metadata);
    }

    public function test_add_menu_item_puts_the_dish_in_an_existing_section_ignoring_case(): void
    {
        $breakfast = CatalogCategory::create(['name' => 'Breakfast']);

        $result = app()->make(AddMenuItem::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['name' => 'Veg Poha', 'price_rupees' => 120, 'food_preference' => 'veg', 'section' => 'breakfast']));

        $this->assertSame('Veg Poha added to the menu at ₹120 in Breakfast.', (string) $result);
        $this->assertTrue(Product::where('name', 'Veg Poha')->sole()->category->is($breakfast));
        $this->assertSame(1, CatalogCategory::count());
    }

    public function test_list_menu_shows_each_dishs_section(): void
    {
        $thali = CatalogCategory::create(['name' => 'Thali']);
        $this->product(['name' => 'Veg Thali', 'catalog_category_id' => $thali->id]);

        $menu = json_decode((string) app()->make(ListMenu::class, ['vendor' => $this->vendor])->handle(new Request), true);

        $this->assertSame('Thali', $menu[0]['section']);
    }

    public function test_add_menu_item_reports_a_missing_required_template_detail_instead_of_creating(): void
    {
        $result = app()->make(AddMenuItem::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['name' => 'Chole Bhature', 'price_rupees' => 120]));

        $this->assertStringStartsWith('The item was not added:', (string) $result);
        $this->assertStringContainsString('Food Preference', (string) $result);
        $this->assertSame(0, Product::count());
    }

    public function test_add_menu_item_does_not_duplicate_an_existing_dish(): void
    {
        $this->product(['name' => 'Veg Thali']);

        $result = app()->make(AddMenuItem::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['name' => 'veg thali', 'price_rupees' => 150, 'food_preference' => 'veg']));

        $this->assertSame('veg thali is already on the menu. Use UpdateProductPrice or SetProductStatus to change it.', (string) $result);
        $this->assertSame(1, Product::count());
    }

    public function test_add_menu_item_schema_asks_for_the_shops_template_fields(): void
    {
        $schema = app()->make(AddMenuItem::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->schema(new JsonSchemaTypeFactory);

        $foodPreference = $schema['food_preference']->toArray();
        $this->assertSame(['veg', 'non_veg', 'egg', 'vegan'], $foodPreference['enum']);
        $this->assertArrayHasKey('spice_level', $schema);
    }

    public function test_message_customer_sends_the_shops_message_to_that_orders_customer(): void
    {
        config(['smartbiz.portal.base_url' => 'https://portal.test/api', 'smartbiz.portal.vendor_uid' => 'central-uid', 'smartbiz.portal.api_token' => 'central-token']);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.sent', 'status' => 'accepted']])]);
        VendorChannel::factory()->for($this->vendor)->create();
        $order = Order::factory()->for(Customer::factory()->for($this->vendor)->state(['phone_number' => '917903152429']))->create(['order_number' => 12, 'customer_name' => 'Ramnik']);

        $result = app()->make(MessageCustomer::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['order_number' => 12, 'message' => '10 min late hoga']));

        $this->assertSame('Sent to Ramnik (order #12).', (string) $result);
        Http::assertSent(fn (HttpRequest $request): bool => $request['phone_number'] === '917903152429'
            && str_ends_with($request['message_body'], "Order #12\n10 min late hoga"));
        $this->assertSame($order->id, OutboundMessage::sole()->order_id);
    }

    public function test_set_accepting_orders_pauses_new_orders(): void
    {
        $result = app()->make(SetAcceptingOrders::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['accepting_orders' => false]));

        $this->assertSame('New orders are now paused.', (string) $result);
        $this->assertFalse($this->vendor->fresh()->is_accepting_orders);
    }

    public function test_update_shop_profile_saves_instagram_and_facebook_links(): void
    {
        $result = app()->make(UpdateShopProfile::class, ['vendor' => $this->vendor, 'member' => $this->owner])
            ->handle(new Request(['instagram_url' => '@meeraboutique', 'facebook_url' => 'facebook.com/meeraboutique']));

        $this->vendor->refresh();
        $this->assertSame('https://instagram.com/meeraboutique', $this->vendor->settings['instagram_url']);
        $this->assertSame('https://facebook.com/meeraboutique', $this->vendor->settings['facebook_url']);
        $this->assertStringContainsString('https://instagram.com/meeraboutique', (string) $result);
        $this->assertSame('vendor.profile_updated', AuditLog::where('action', 'vendor.profile_updated')->sole()->action);
    }

    public function test_add_menu_item_creates_a_boutique_service_from_the_services_section(): void
    {
        app(SyncBusinessTemplates::class)->handle();
        $boutique = Vendor::factory()->boutique()->create();
        app(TenantContext::class)->set($boutique);
        $owner = VendorMember::factory()->for($boutique)->owner()->create();

        $result = app()->make(AddMenuItem::class, ['vendor' => $boutique, 'member' => $owner])
            ->handle(new Request(['name' => 'Stitching', 'price_rupees' => 500, 'section' => 'Services']));

        $product = Product::where('name', 'Stitching')->sole();

        $this->assertSame('Stitching added to the menu at ₹500 in Services.', (string) $result);
        $this->assertTrue($product->isService());
        $this->assertSame('Services', $product->category?->name);
        $this->assertSame(50000, $product->price_paise);
    }

    public function test_list_menu_marks_boutique_services(): void
    {
        app(SyncBusinessTemplates::class)->handle();
        $boutique = Vendor::factory()->boutique()->create();
        app(TenantContext::class)->set($boutique);
        $this->product(['name' => 'Stitching', 'price_paise' => 49900, 'properties' => ['kind' => 'service']], $boutique);

        $menu = json_decode((string) app()->make(ListMenu::class, ['vendor' => $boutique])->handle(new Request), true);

        $this->assertSame('service', $menu[0]['kind']);
        $this->assertSame('Stitching', $menu[0]['name']);
    }

    public function test_share_product_includes_the_product_page_and_saved_profile_links(): void
    {
        $this->vendor->update(['settings' => [
            'instagram_url' => 'https://instagram.com/meeraboutique',
            'facebook_url' => 'https://facebook.com/meeraboutique',
        ]]);
        $product = $this->product(['name' => 'Cotton Kurti', 'price_paise' => 129900]);

        $result = (string) app()->make(ShareProduct::class, ['vendor' => $this->vendor])
            ->handle(new Request(['product_id' => $product->id]));

        $this->assertStringContainsString('Cotton Kurti', $result);
        $this->assertStringContainsString(route('menu.product', [$this->vendor->shop_code, $product->id]), $result);
        $this->assertStringContainsString('Instagram: https://instagram.com/meeraboutique', $result);
        $this->assertStringContainsString('Facebook: https://facebook.com/meeraboutique', $result);
    }
}

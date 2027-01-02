<?php

namespace Tests\Feature\Modules\Assistant\Jobs;

use App\Modules\Assistant\Jobs\HandleOwnerOption;
use App\Modules\Assistant\Services\OwnerMenu;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HandleOwnerOptionTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '918851613806';

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
            'smartbiz.whatsapp.central_display_number' => '+91 83681 42191',
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $this->vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
    }

    private function product(array $attributes): Product
    {
        return app(TenantContext::class)->run($this->vendor, fn (): Product => Product::factory()->for($this->vendor)->create($attributes));
    }

    private function choose(string $option, string $phoneNumber = self::OWNER_PHONE): void
    {
        HandleOwnerOption::dispatchSync(InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => $phoneNumber,
            'body' => 'option',
            'payload' => [],
            'vendor_id' => $this->vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]), $option);
    }

    public function test_a_small_menu_lists_every_item_in_menu_order_with_its_stock(): void
    {
        $this->product(['name' => 'Veg Thali', 'price_paise' => 12000]);
        $this->product(['name' => 'Aloo Paratha', 'status' => ProductStatus::Draft, 'price_paise' => 6000]);
        $this->product(['name' => 'Old Dish', 'status' => ProductStatus::Archived]);

        $this->choose(OwnerMenu::STOCK);

        Http::assertSent(function (Request $request): bool {
            $rows = array_values($request['list_data']['sections']['section_1']['rows'] ?? []);

            return $request['interactive_type'] === 'list'
                && array_column($rows, 'title') === ['Aloo Paratha', 'Veg Thali']
                && str_contains($rows[0]['description'], '🔴 Khatam')
                && str_contains($rows[1]['description'], '🟢 Menu par · ₹120');
        });
    }

    public function test_a_big_menu_is_listed_by_section_then_paged_within_a_section(): void
    {
        [$breakfast, $mains] = app(TenantContext::class)->run($this->vendor, fn (): array => [
            CatalogCategory::create(['name' => 'Breakfast', 'sort_order' => 1]),
            CatalogCategory::create(['name' => 'Main Course', 'sort_order' => 2]),
        ]);
        $this->product(['name' => 'Veg Poha', 'catalog_category_id' => $breakfast->id, 'status' => ProductStatus::Draft]);
        foreach (range(1, 12) as $position) {
            $this->product(['name' => "Curry {$position}", 'catalog_category_id' => $mains->id, 'sort_order' => $position]);
        }

        $this->choose(OwnerMenu::STOCK);

        Http::assertSent(function (Request $request) use ($breakfast, $mains): bool {
            $rows = array_values($request['list_data']['sections']['section_1']['rows']);

            return array_column($rows, 'id') === ["owner:stock:{$breakfast->id}:1", "owner:stock:{$mains->id}:1"]
                && $rows[0]['description'] === '1 items · 1 khatam'
                && $rows[1]['title'] === 'Main Course';
        });

        $this->choose(HandleOwnerOption::SECTION_PREFIX."{$mains->id}:1");
        $this->choose(HandleOwnerOption::SECTION_PREFIX."{$mains->id}:2");

        Http::assertSent(function (Request $request) use ($mains): bool {
            $rows = array_values($request['list_data']['sections']['section_1']['rows'] ?? []);

            return count($rows) === 10
                && $rows[0]['title'] === 'Curry 1'
                && $rows[9]['id'] === "owner:stock:{$mains->id}:2";
        });
        Http::assertSent(function (Request $request): bool {
            $rows = array_values($request['list_data']['sections']['section_1']['rows'] ?? []);

            return array_column($rows, 'title') === ['Curry 10', 'Curry 11', 'Curry 12'];
        });
    }

    public function test_tapping_an_item_marks_it_sold_out_and_shows_the_list_again(): void
    {
        $thali = $this->product(['name' => 'Veg Thali']);

        $this->choose(HandleOwnerOption::TOGGLE_PREFIX.$thali->id);

        $this->assertSame(ProductStatus::Draft, $thali->fresh()->status);
        $this->assertSame('whatsapp_options', AuditLog::where('action', 'product.status_updated')->sole()->metadata['via']);
        Http::assertSent(fn (Request $request): bool => str_contains($request['body_text'], 'Veg Thali* khatam mark ho gaya')
            && $request['interactive_type'] === 'list');
    }

    public function test_tapping_a_sold_out_item_brings_it_back(): void
    {
        $thali = $this->product(['name' => 'Veg Thali', 'status' => ProductStatus::Draft]);

        $this->choose(HandleOwnerOption::TOGGLE_PREFIX.$thali->id);

        $this->assertSame(ProductStatus::Active, $thali->fresh()->status);
    }

    public function test_cannot_toggle_another_shops_item(): void
    {
        $otherVendor = Vendor::factory()->create();
        $otherDish = app(TenantContext::class)->run($otherVendor, fn (): Product => Product::factory()->for($otherVendor)->create());

        $this->choose(HandleOwnerOption::TOGGLE_PREFIX.$otherDish->id);

        $this->assertSame(ProductStatus::Active, $otherDish->fresh()->status);
    }

    public function test_sends_a_forwardable_shop_link(): void
    {
        $this->choose(OwnerMenu::SHARE);

        Http::assertSent(fn (Request $request): bool => str_contains((string) $request['message_body'], route('menu.show', $this->vendor->shop_code))
            && str_contains((string) $request['message_body'], 'https://wa.me/918368142191?text='.rawurlencode($this->vendor->shop_code.' menu'))
            && str_contains((string) $request['message_body'], 'Neekita Cloud Kitchen'));
        Http::assertSentCount(2);
    }

    public function test_shop_link_share_includes_saved_facebook_and_instagram_links(): void
    {
        $this->vendor->update(['settings' => [
            'pickup_enabled' => true,
            'instagram_url' => 'https://instagram.com/neekita',
            'facebook_url' => 'https://facebook.com/neekita',
        ]]);

        $this->choose(OwnerMenu::SHARE);

        Http::assertSent(fn (Request $request): bool => str_contains((string) $request['message_body'], 'Instagram: https://instagram.com/neekita')
            && str_contains((string) $request['message_body'], 'Facebook: https://facebook.com/neekita'));
    }

    public function test_orders_dikhao_sends_each_waiting_order_with_its_buttons(): void
    {
        $customer = Customer::factory()->for($this->vendor)->create();
        Order::factory()->for($customer)->create(['order_number' => 1, 'status' => OrderStatus::Accepted]);
        Order::factory()->for($customer)->create(['order_number' => 2]);
        Order::factory()->for($customer)->create(['order_number' => 3]);

        $this->choose(OwnerMenu::PENDING);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains($request['body_text'], 'Naya order #2')
            && $request['buttons'] === ['1' => '✅ Accept #2', '2' => '❌ Reject #2']);
    }

    public function test_orders_dikhao_says_when_nothing_is_waiting(): void
    {
        $this->choose(OwnerMenu::PENDING);

        Http::assertSent(fn (Request $request): bool => str_contains($request['message_body'], 'Koi naya order pending nahi hai'));
    }

    public function test_a_boutique_stock_list_uses_product_wording(): void
    {
        $boutique = Vendor::factory()->boutique()->create(['business_name' => 'Meera Boutique']);
        VendorChannel::factory()->for($boutique)->create();
        VendorMember::factory()->for($boutique)->owner()->create(['phone_number' => '917903152429']);
        app(TenantContext::class)->run($boutique, fn (): Product => Product::factory()->for($boutique)->create([
            'name' => 'Cotton Kurti',
            'price_paise' => 129900,
        ]));

        HandleOwnerOption::dispatchSync(InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => '917903152429',
            'body' => 'option',
            'payload' => [],
            'vendor_id' => $boutique->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]), OwnerMenu::STOCK);

        Http::assertSent(function (Request $request): bool {
            $rows = array_values($request['list_data']['sections']['section_1']['rows'] ?? []);

            return $request['interactive_type'] === 'list'
                && str_contains($request['body_text'], 'Aapka product')
                && str_contains($rows[0]['description'] ?? '', '🟢 Product par · ₹1,299');
        });
    }

    public function test_delivery_staff_get_nothing(): void
    {
        VendorMember::factory()->for($this->vendor)->create(['phone_number' => '919000000002', 'role' => VendorMemberRole::Delivery, 'verified_at' => now()]);

        $this->choose(OwnerMenu::STOCK, '919000000002');

        Http::assertNothingSent();
    }
}

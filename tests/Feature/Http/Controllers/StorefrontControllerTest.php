<?php

namespace Tests\Feature\Http\Controllers;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\NotifyOrderPlaced;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StorefrontControllerTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([NotifyOrderPlaced::class]);

        $this->vendor = Vendor::factory()->create([
            'business_name' => 'Neekita Cloud Kitchen',
            'settings' => ['pickup_enabled' => true, 'delivery_enabled' => true, 'delivery_fee_paise' => 3000],
        ]);
        $this->customer = Customer::factory()->for($this->vendor)->create(['phone_number' => '917903152429', 'name' => 'Ramnik']);
    }

    private function product(array $attributes = [], ?Vendor $vendor = null): Product
    {
        $vendor ??= $this->vendor;

        return app(TenantContext::class)->run($vendor, fn (): Product => Product::factory()->for($vendor)->create($attributes));
    }

    private function menuUrl(): string
    {
        return app(StorefrontLink::class)->menu($this->customer);
    }

    private function placeOrderUrl(): string
    {
        return app(StorefrontLink::class)->placeOrder($this->customer);
    }

    public function test_shows_a_dish_photo_on_the_restaurant_menu(): void
    {
        $this->product(['name' => 'Veg Thali', 'image_path' => 'products/1/thali.jpg']);

        $this->get($this->menuUrl())
            ->assertOk()
            ->assertSee('Veg Thali')
            ->assertSee('ADD')
            ->assertSee('/storage/products/1/thali.jpg', false)
            ->assertDontSee('WhatsApp number');
    }

    public function test_shows_only_this_shops_active_items(): void
    {
        $this->product(['name' => 'Veg Thali', 'price_paise' => 12000]);
        $this->product(['name' => 'Hidden Dish', 'status' => ProductStatus::Draft]);
        $this->product(['name' => 'Other Shop Dish'], Vendor::factory()->create());

        $this->get($this->menuUrl())
            ->assertOk()
            ->assertSee('Neekita Cloud Kitchen')
            ->assertSee('Veg Thali')
            ->assertSee('₹120')
            ->assertDontSee('Hidden Dish')
            ->assertDontSee('Other Shop Dish');
    }

    public function test_shows_dishes_under_their_sections_in_menu_order(): void
    {
        [$breakfast, $thali] = app(TenantContext::class)->run($this->vendor, fn (): array => [
            CatalogCategory::create(['name' => 'Breakfast', 'sort_order' => 1]),
            CatalogCategory::create(['name' => 'Thali', 'sort_order' => 2]),
        ]);
        $this->product(['name' => 'Veg Thali', 'catalog_category_id' => $thali->id]);
        $this->product(['name' => 'Veg Poha', 'catalog_category_id' => $breakfast->id]);
        $this->product(['name' => 'Lassi']);

        $this->get($this->menuUrl())
            ->assertOk()
            ->assertSeeInOrder(['Breakfast', 'Veg Poha', 'Thali', 'Veg Thali', 'Aur items', 'Lassi']);
    }

    public function test_offers_to_repeat_the_last_order_with_dishes_still_on_the_menu(): void
    {
        $thali = $this->product(['name' => 'Veg Thali']);
        $hidden = $this->product(['name' => 'Gone Dish', 'status' => ProductStatus::Draft]);
        $order = Order::factory()->for($this->customer)->create(['status' => OrderStatus::Completed]);
        app(TenantContext::class)->run($this->vendor, function () use ($order, $thali, $hidden): void {
            $order->items()->create(['product_id' => $thali->id, 'name' => 'Veg Thali', 'unit_price_paise' => 12000, 'quantity' => 2, 'line_total_paise' => 24000]);
            $order->items()->create(['product_id' => $hidden->id, 'name' => 'Gone Dish', 'unit_price_paise' => 5000, 'quantity' => 1, 'line_total_paise' => 5000]);
        });

        $this->get($this->menuUrl())
            ->assertOk()
            ->assertSee('Pichhla order')
            ->assertSee('2 x Veg Thali')
            ->assertSee('data-quantities=\'{"'.$thali->id.'":2}\'', false)
            ->assertDontSee('Gone Dish');
    }

    public function test_a_first_time_customer_sees_no_repeat_option(): void
    {
        $this->product();

        $this->get($this->menuUrl())->assertOk()->assertDontSee('Pichhla order');
    }

    public function test_rejects_a_link_without_a_valid_signature(): void
    {
        $this->get(route('storefront.show', $this->customer))
            ->assertForbidden()
            ->assertSee('Yeh link purana ho gaya hai');
    }

    public function test_rejects_an_expired_link(): void
    {
        $url = $this->menuUrl();

        $this->travel(StorefrontLink::VALID_HOURS + 1)->hours();

        $this->get($url)->assertForbidden();
    }

    public function test_places_a_delivery_order_with_menu_prices_and_notifies(): void
    {
        $thali = $this->product(['name' => 'Veg Thali', 'price_paise' => 12000]);
        $biryani = $this->product(['name' => 'Chicken Biryani', 'price_paise' => 18000]);
        $notOrdered = $this->product(['name' => 'Rajma Chawal']);

        $response = $this->post($this->placeOrderUrl(), [
            'customer_name' => 'Ramnik',
            'fulfilment' => 'delivery',
            'delivery_address' => 'Flat 12, MG Road',
            'notes' => 'Kam teekha',
            'items' => [
                $thali->id => ['selected' => '1', 'quantity' => '2'],
                $biryani->id => ['selected' => '1', 'quantity' => '1'],
                $notOrdered->id => ['quantity' => '3'],
            ],
        ]);

        $order = Order::sole();
        $response->assertRedirectContains('/order/confirmed/'.$order->id);
        $this->assertSame(1, $order->order_number);
        $this->assertSame(OrderStatus::Placed, $order->status);
        $this->assertSame(Fulfilment::Delivery, $order->fulfilment);
        $this->assertSame(42000, $order->subtotal_paise);
        $this->assertSame(3000, $order->delivery_fee_paise);
        $this->assertSame(45000, $order->total_paise);
        $this->assertSame('917903152429', $order->customer_phone_number);
        $this->assertSame(['Veg Thali' => 2, 'Chicken Biryani' => 1], $order->items->pluck('quantity', 'name')->all());
        $this->assertSame('Flat 12, MG Road', $this->customer->fresh()->last_delivery_address);
        Queue::assertPushed(NotifyOrderPlaced::class, fn (NotifyOrderPlaced $job): bool => $job->order->is($order));
    }

    public function test_numbers_orders_per_shop(): void
    {
        $thali = $this->product(['price_paise' => 12000]);
        $otherVendor = Vendor::factory()->create();
        Order::factory()->for(Customer::factory()->for($otherVendor))->count(3)->sequence(fn ($sequence) => ['order_number' => $sequence->index + 1])->create();

        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'pickup', 'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']]]);
        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'pickup', 'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']]]);

        $this->assertSame([1, 2], Order::where('vendor_id', $this->vendor->id)->orderBy('id')->pluck('order_number')->all());
    }

    public function test_requires_a_delivery_address_for_delivery(): void
    {
        $thali = $this->product();

        $this->from($this->menuUrl())
            ->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'delivery', 'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']]])
            ->assertSessionHasErrors('delivery_address');

        $this->assertSame(0, Order::count());
    }

    public function test_requires_at_least_one_selected_item(): void
    {
        $thali = $this->product();

        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'pickup', 'items' => [$thali->id => ['quantity' => '2']]])
            ->assertSessionHasErrors('quantities');

        $this->assertSame(0, Order::count());
    }

    public function test_cannot_order_another_shops_or_hidden_items(): void
    {
        $otherShopDish = $this->product([], Vendor::factory()->create());
        $hiddenDish = $this->product(['status' => ProductStatus::Draft]);

        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'pickup', 'items' => [$otherShopDish->id => ['selected' => '1', 'quantity' => '1']]])
            ->assertSessionHasErrors('quantities');
        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'pickup', 'items' => [$hiddenDish->id => ['selected' => '1', 'quantity' => '1']]])
            ->assertSessionHasErrors('quantities');

        $this->assertSame(0, Order::count());
    }

    public function test_rejects_orders_while_the_shop_is_paused(): void
    {
        $thali = $this->product();
        $this->vendor->update(['is_accepting_orders' => false]);

        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'pickup', 'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']]])
            ->assertSessionHasErrors('order');

        $this->assertSame(0, Order::count());
    }

    public function test_rejects_delivery_when_the_shop_only_offers_pickup(): void
    {
        $thali = $this->product();
        $this->vendor->update(['settings' => ['pickup_enabled' => true, 'delivery_enabled' => false]]);

        $this->post($this->placeOrderUrl(), ['customer_name' => 'Ramnik', 'fulfilment' => 'delivery', 'delivery_address' => 'MG Road', 'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']]])
            ->assertSessionHasErrors('fulfilment');

        $this->assertSame(0, Order::count());
    }

    public function test_confirmation_page_shows_the_order_summary(): void
    {
        $order = Order::factory()->for($this->customer)->create(['order_number' => 7, 'total_paise' => 24000]);

        $this->get(app(StorefrontLink::class)->confirmation($order))
            ->assertOk()
            ->assertSee('Order #7 bhej diya!')
            ->assertSee('₹240');
    }
}

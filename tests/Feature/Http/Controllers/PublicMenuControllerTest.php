<?php

namespace Tests\Feature\Http\Controllers;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Jobs\NotifyOrderPlaced;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicMenuControllerTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([NotifyOrderPlaced::class]);

        $this->vendor = Vendor::factory()->create([
            'business_name' => 'Tasty Box Cloud Kitchen',
            'settings' => ['pickup_enabled' => true, 'delivery_enabled' => true],
        ]);
    }

    private function product(array $attributes = [], ?Vendor $vendor = null): Product
    {
        $vendor ??= $this->vendor;

        return app(TenantContext::class)->run($vendor, fn (): Product => Product::factory()->for($vendor)->create($attributes));
    }

    public function test_opens_the_shop_menu_from_a_shareable_link(): void
    {
        $this->product(['name' => 'Veg Thali', 'price_paise' => 10000]);
        $this->product(['name' => 'Hidden Dish', 'status' => ProductStatus::Draft]);
        $this->product(['name' => 'Other Shop Dish'], Vendor::factory()->create());

        $this->get(route('menu.show', mb_strtolower($this->vendor->shop_code)))
            ->assertOk()
            ->assertSee('Tasty Box Cloud Kitchen')
            ->assertSee('Veg Thali')
            ->assertSee('WhatsApp number')
            ->assertDontSee('Hidden Dish')
            ->assertDontSee('Other Shop Dish')
            ->assertDontSee('Service · chahiye to ADD karein, nahi to skip karein');
    }

    public function test_returns_not_found_for_an_unknown_or_inactive_shop(): void
    {
        Vendor::factory()->suspended()->create(['shop_code' => 'DC1999']);

        $this->get(route('menu.show', 'DC1888'))->assertNotFound();
        $this->get(route('menu.show', 'DC1999'))->assertNotFound();
        $this->post(route('menu.store', 'DC1999'), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [1 => ['selected' => '1', 'quantity' => '1']],
        ])->assertNotFound();
    }

    public function test_places_an_order_and_creates_the_customer_from_the_whatsapp_number(): void
    {
        $thali = $this->product(['name' => 'Veg Thali', 'price_paise' => 10000]);

        $response = $this->post(route('menu.store', $this->vendor->shop_code), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [$thali->id => ['selected' => '1', 'quantity' => '2']],
        ]);

        $order = Order::sole();
        $customer = Customer::sole();

        $response->assertRedirectContains('/order/confirmed/'.$order->id);
        $this->assertSame('919876543210', $customer->phone_number);
        $this->assertSame('Asha', $customer->name);
        $this->assertSame($this->vendor->id, $customer->vendor_id);
        $this->assertSame('919876543210', $order->customer_phone_number);
        $this->assertSame(20000, $order->total_paise);
        Queue::assertPushed(NotifyOrderPlaced::class, fn (NotifyOrderPlaced $job): bool => $job->order->is($order));
    }

    public function test_reuses_the_existing_customer_for_the_same_whatsapp_number(): void
    {
        $thali = $this->product(['price_paise' => 10000]);
        $customer = Customer::factory()->for($this->vendor)->create([
            'phone_number' => '919876543210',
            'name' => 'Old Name',
        ]);

        $this->post(route('menu.store', $this->vendor->shop_code), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']],
        ]);

        $this->assertSame(1, Customer::count());
        $this->assertSame($customer->id, Order::sole()->customer_id);
        $this->assertSame('Asha', $customer->fresh()->name);
    }

    public function test_requires_a_whatsapp_number(): void
    {
        $thali = $this->product();

        $this->from(route('menu.show', $this->vendor->shop_code))
            ->post(route('menu.store', $this->vendor->shop_code), [
                'customer_name' => 'Asha',
                'fulfilment' => 'pickup',
                'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']],
            ])
            ->assertSessionHasErrors(['phone_number' => 'Please enter your WhatsApp number.']);

        $this->assertSame(0, Order::count());
    }

    public function test_rejects_an_invalid_whatsapp_number(): void
    {
        $thali = $this->product();

        $this->from(route('menu.show', $this->vendor->shop_code))
            ->post(route('menu.store', $this->vendor->shop_code), [
                'customer_name' => 'Asha',
                'phone_number' => '123',
                'fulfilment' => 'pickup',
                'items' => [$thali->id => ['selected' => '1', 'quantity' => '1']],
            ])
            ->assertSessionHasErrors(['phone_number' => 'Please enter a valid WhatsApp number.']);

        $this->assertSame(0, Order::count());
    }

    public function test_cannot_order_another_shops_items(): void
    {
        $otherShopDish = $this->product([], Vendor::factory()->create());

        $this->post(route('menu.store', $this->vendor->shop_code), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [$otherShopDish->id => ['selected' => '1', 'quantity' => '1']],
        ])->assertSessionHasErrors('quantities');

        $this->assertSame(0, Order::count());
    }
}

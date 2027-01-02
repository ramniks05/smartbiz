<?php

namespace Tests\Feature\Http\Controllers;

use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Ordering\Jobs\NotifyOrderPlaced;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BoutiqueStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([NotifyOrderPlaced::class]);
        app(SyncBusinessTemplates::class)->handle();

        $this->vendor = Vendor::factory()->boutique()->create([
            'business_name' => 'VIBE Designer Boutique',
            'address' => '8B, Galaxy North Avenue 2, Gaur City 2',
            'city' => 'Greater Noida',
            'settings' => [
                'pickup_enabled' => true,
                'delivery_enabled' => true,
                'delivery_fee_paise' => 5000,
                'tagline' => 'Designer fashion, customised stitching and personalised styling.',
            ],
        ]);
    }

    public function test_shows_the_boutique_catalogue_with_sizes(): void
    {
        $kurti = $this->product(['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900, 'properties' => ['fabric' => 'Cotton', 'color' => 'Maroon']]);
        $this->variant($kurti, 'M', 129900);

        $this->get(route('menu.show', $this->vendor->shop_code))
            ->assertOk()
            ->assertSee('VIBE Designer Boutique')
            ->assertSee('Designer fashion, customised stitching and personalised styling.')
            ->assertSee('8B, Galaxy North Avenue 2, Gaur City 2')
            ->assertSee('Greater Noida')
            ->assertSee('Catalogue')
            ->assertSee('Cotton Anarkali Kurti')
            ->assertSee('Size M')
            ->assertSee('Cotton · Maroon')
            ->assertDontSee('Jaise: kam teekha')
            ->assertSee('Jaise: size M, maroon colour')
            ->assertSee('Open')
            ->assertSee('Share')
            ->assertSee(route('menu.product', [$this->vendor->shop_code, $kurti->id]), false);
    }

    public function test_places_an_order_for_a_chosen_size(): void
    {
        $kurti = $this->product(['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900, 'properties' => ['fabric' => 'Cotton']]);
        $size = $this->variant($kurti, 'M', 129900);

        $response = $this->post(route('menu.store', $this->vendor->shop_code), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [
                'v'.$size->id => [
                    'selected' => '1',
                    'quantity' => '2',
                    'product_id' => $kurti->id,
                    'variant_id' => $size->id,
                ],
            ],
        ]);

        $order = Order::sole();

        $response->assertRedirectContains('/order/confirmed/'.$order->id);
        $this->assertSame(259800, $order->total_paise);
        $this->assertSame('Cotton Anarkali Kurti (M)', $order->items->sole()->name);
        $this->assertSame($size->id, $order->items->sole()->product_variant_id);
        Queue::assertPushed(NotifyOrderPlaced::class);
    }

    public function test_shows_boutique_services_the_customer_can_add_or_skip(): void
    {
        $this->product(['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900, 'properties' => ['fabric' => 'Cotton']]);
        $this->product(['name' => 'Customised Stitching', 'price_paise' => 149900, 'description' => 'Designer stitching made to your fit and style.', 'properties' => ['kind' => 'service']]);
        $this->product(['name' => 'Hidden Alteration', 'price_paise' => 19900, 'status' => ProductStatus::Draft, 'properties' => ['kind' => 'service']]);

        $this->get(route('menu.show', $this->vendor->shop_code))
            ->assertOk()
            ->assertSee('Customised Stitching')
            ->assertSee('Designer stitching made to your fit and style.')
            ->assertSee('Service · chahiye to ADD karein, nahi to skip karein')
            ->assertSee('Open')
            ->assertDontSee('Hidden Alteration');
    }

    public function test_places_an_order_for_a_chosen_service(): void
    {
        $stitching = $this->product(['name' => 'Stitching', 'price_paise' => 49900, 'properties' => ['kind' => 'service']]);

        $response = $this->post(route('menu.store', $this->vendor->shop_code), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [
                $stitching->id => ['selected' => '1', 'quantity' => '1'],
            ],
        ]);

        $order = Order::sole();

        $response->assertRedirectContains('/order/confirmed/'.$order->id);
        $this->assertSame(49900, $order->total_paise);
        $this->assertSame('Stitching', $order->items->sole()->name);
        Queue::assertPushed(NotifyOrderPlaced::class);
    }

    public function test_rejects_a_sized_item_without_a_size(): void
    {
        $kurti = $this->product(['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900, 'properties' => ['fabric' => 'Cotton']]);
        $this->variant($kurti, 'M', 129900);

        $this->post(route('menu.store', $this->vendor->shop_code), [
            'customer_name' => 'Asha',
            'phone_number' => '9876543210',
            'fulfilment' => 'pickup',
            'items' => [$kurti->id => ['selected' => '1', 'quantity' => '1']],
        ])->assertSessionHasErrors('quantities');

        $this->assertSame(0, Order::count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes): Product
    {
        return app(TenantContext::class)->run($this->vendor, fn (): Product => Product::factory()->for($this->vendor)->create($attributes));
    }

    private function variant(Product $product, string $name, int $pricePaise): ProductVariant
    {
        return app(TenantContext::class)->run($this->vendor, fn (): ProductVariant => ProductVariant::create([
            'product_id' => $product->id,
            'name' => $name,
            'price_paise' => $pricePaise,
            'is_default' => true,
            'sort_order' => 1,
            'is_active' => true,
        ]));
    }
}

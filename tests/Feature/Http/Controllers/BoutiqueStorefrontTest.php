<?php

namespace Tests\Feature\Http\Controllers;

use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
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
            'business_name' => 'Meera Boutique',
            'settings' => ['pickup_enabled' => true, 'delivery_enabled' => true, 'delivery_fee_paise' => 5000],
        ]);
    }

    public function test_shows_the_boutique_catalogue_with_sizes(): void
    {
        $kurti = $this->product(['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900, 'properties' => ['fabric' => 'Cotton', 'color' => 'Maroon']]);
        $this->variant($kurti, 'M', 129900);

        $this->get(route('menu.show', $this->vendor->shop_code))
            ->assertOk()
            ->assertSee('Meera Boutique')
            ->assertSee('Catalogue')
            ->assertSee('Cotton Anarkali Kurti')
            ->assertSee('Size M')
            ->assertSee('Cotton · Maroon')
            ->assertDontSee('Jaise: kam teekha')
            ->assertSee('Jaise: size M, maroon colour');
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

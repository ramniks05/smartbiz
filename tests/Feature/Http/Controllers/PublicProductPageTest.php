<?php

namespace Tests\Feature\Http\Controllers;

use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicProductPageTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        app(SyncBusinessTemplates::class)->handle();

        $this->vendor = Vendor::factory()->boutique()->create([
            'business_name' => 'Meera Boutique',
            'settings' => [
                'pickup_enabled' => true,
                'facebook_url' => 'https://facebook.com/meeraboutique',
                'instagram_url' => 'https://instagram.com/meeraboutique',
            ],
        ]);
    }

    public function test_opens_a_boutique_product_in_full_size_with_share_links(): void
    {
        $kurti = $this->product([
            'name' => 'Cotton Anarkali Kurti',
            'price_paise' => 129900,
            'description' => 'Soft cotton, flared hem.',
            'image_path' => 'products/kurti.jpg',
            'properties' => ['fabric' => 'Cotton', 'color' => 'Maroon'],
        ]);
        $this->variant($kurti, 'M', 129900);

        $this->get(route('menu.product', [$this->vendor->shop_code, $kurti->id]))
            ->assertOk()
            ->assertSee('Cotton Anarkali Kurti')
            ->assertSee('Soft cotton, flared hem.')
            ->assertSee('Cotton · Maroon')
            ->assertSee('Sizes:')
            ->assertSee('/storage/products/kurti.jpg', false)
            ->assertSee('Share')
            ->assertSee(route('menu.product', [$this->vendor->shop_code, $kurti->id]), false)
            ->assertSee('https://instagram.com/meeraboutique', false)
            ->assertSee('https://facebook.com/meeraboutique', false)
            ->assertSee('Instagram: https://instagram.com/meeraboutique')
            ->assertSee('Facebook: https://facebook.com/meeraboutique');
    }

    public function test_hides_a_draft_or_another_shops_product(): void
    {
        $hidden = $this->product(['name' => 'Hidden Kurti', 'status' => ProductStatus::Draft]);
        $otherShop = Vendor::factory()->boutique()->create();
        $otherProduct = app(TenantContext::class)->run($otherShop, fn (): Product => Product::factory()->for($otherShop)->create(['name' => 'Other Kurti']));

        $this->get(route('menu.product', [$this->vendor->shop_code, $hidden->id]))->assertNotFound();
        $this->get(route('menu.product', [$this->vendor->shop_code, $otherProduct->id]))->assertNotFound();
    }

    public function test_catalogue_offers_open_and_share_for_boutique_products(): void
    {
        $kurti = $this->product(['name' => 'Cotton Anarkali Kurti', 'price_paise' => 129900]);

        $this->get(route('menu.show', $this->vendor->shop_code))
            ->assertOk()
            ->assertSee('Open')
            ->assertSee('Share')
            ->assertSee(route('menu.product', [$this->vendor->shop_code, $kurti->id]), false)
            ->assertSee('https://instagram.com/meeraboutique', false);
    }

    public function test_opens_a_boutique_service_without_treating_it_as_a_sized_product(): void
    {
        $service = $this->product([
            'name' => 'Stitching',
            'price_paise' => 49900,
            'description' => 'Custom stitching.',
            'properties' => ['kind' => 'service'],
        ]);

        $this->get(route('menu.product', [$this->vendor->shop_code, $service->id]))
            ->assertOk()
            ->assertSee('Stitching')
            ->assertSee('Custom stitching.')
            ->assertSee('Yeh service catalogue par ADD karke order ke saath le sakte hain.')
            ->assertDontSee('Sizes:');
    }

    public function test_escapes_dangerous_product_names_on_the_product_page(): void
    {
        $product = $this->product(['name' => "O'Reilly <script>alert('xss')</script>"]);

        $this->get(route('menu.product', [$this->vendor->shop_code, $product->id]))
            ->assertOk()
            ->assertSee("O'Reilly <script>alert('xss')</script>")
            ->assertDontSee("<script>alert('xss')</script>", false);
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

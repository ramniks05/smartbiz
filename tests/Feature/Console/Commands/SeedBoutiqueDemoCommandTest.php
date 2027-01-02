<?php

namespace Tests\Feature\Console\Commands;

use App\Console\Commands\SeedBoutiqueDemoCommand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedBoutiqueDemoCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_boutique_demo_shop_with_catalogue_sizes_and_photos(): void
    {
        $this->artisan('demo:boutique')->assertSuccessful();

        $vendor = Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::BUSINESS_NAME)->sole();

        $this->assertSame('boutique', $vendor->businessType->code);
        $this->assertTrue($vendor->is_accepting_orders);
        $this->assertSame('917903152429', $vendor->members()->sole()->phone_number);

        $products = app(TenantContext::class)->run($vendor, fn () => Product::query()->with('variants')->get());

        $this->assertGreaterThanOrEqual(10, $products->count());
        $this->assertTrue($products->every(fn (Product $product): bool => filled($product->image_path)));
        $this->assertTrue($products->firstWhere('name', 'Cotton Anarkali Kurti')->variants->isNotEmpty());
        $this->assertSame(0, ProductVariant::withoutGlobalScopes()->where('vendor_id', '!=', $vendor->id)->count());
    }

    public function test_running_twice_does_not_duplicate_the_shop_or_items(): void
    {
        $this->artisan('demo:boutique')->assertSuccessful();
        $this->artisan('demo:boutique')->assertSuccessful();

        $vendor = Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::BUSINESS_NAME)->sole();

        $this->assertSame(1, Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::BUSINESS_NAME)->count());
        $this->assertSame(
            app(TenantContext::class)->run($vendor, fn (): int => Product::query()->count()),
            app(TenantContext::class)->run($vendor, fn (): int => Product::query()->distinct('name')->count('name')),
        );
    }
}

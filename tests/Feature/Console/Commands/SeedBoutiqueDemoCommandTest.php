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
        $this->assertSame(SeedBoutiqueDemoCommand::OWNER_NAME, $vendor->owner_name);
        $this->assertSame(SeedBoutiqueDemoCommand::ADDRESS, $vendor->address);
        $this->assertSame(SeedBoutiqueDemoCommand::CITY, $vendor->city);
        $this->assertSame('917903152429', $vendor->members()->sole()->phone_number);
        $this->assertSame(SeedBoutiqueDemoCommand::OWNER_NAME, $vendor->members()->sole()->name);

        $products = app(TenantContext::class)->run($vendor, fn () => Product::query()->with('variants')->get());
        $clothes = $products->reject(fn (Product $product): bool => $product->isService());
        $services = $products->filter(fn (Product $product): bool => $product->isService());

        $this->assertGreaterThanOrEqual(10, $clothes->count());
        $this->assertTrue($clothes->every(fn (Product $product): bool => filled($product->image_path)));
        $this->assertTrue($clothes->firstWhere('name', 'Cotton Anarkali Kurti')->variants->isNotEmpty());
        $this->assertEqualsCanonicalizing(['Customised Stitching', 'Suit Stitching', 'Blouse Stitching', 'Alteration', 'Personalised Styling'], $services->pluck('name')->all());
        $this->assertTrue($services->every(fn (Product $product): bool => blank($product->image_path)));
        $this->assertSame(0, ProductVariant::withoutGlobalScopes()->where('vendor_id', '!=', $vendor->id)->count());
    }

    public function test_renames_the_legacy_demo_boutique_to_vibe(): void
    {
        $this->artisan('demo:boutique')->assertSuccessful();
        $vendor = Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::BUSINESS_NAME)->sole();
        $vendor->update(['business_name' => SeedBoutiqueDemoCommand::LEGACY_BUSINESS_NAME]);

        $this->artisan('demo:boutique')->assertSuccessful();

        $this->assertSame(1, Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::BUSINESS_NAME)->count());
        $this->assertSame(0, Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::LEGACY_BUSINESS_NAME)->count());
        $this->assertSame($vendor->id, Vendor::query()->where('business_name', SeedBoutiqueDemoCommand::BUSINESS_NAME)->sole()->id);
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

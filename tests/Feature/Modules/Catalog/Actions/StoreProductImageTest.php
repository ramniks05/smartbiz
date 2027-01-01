<?php

namespace Tests\Feature\Modules\Catalog\Actions;

use App\Modules\Catalog\Actions\StoreProductImage;
use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class StoreProductImageTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function test_saves_a_dish_photo_and_replaces_the_previous_one(): void
    {
        Storage::fake('public');

        $vendor = Vendor::factory()->create();
        $product = app(TenantContext::class)->run($vendor, fn (): Product => Product::factory()->for($vendor)->create(['name' => 'Paneer Tikka']));
        $png = base64_decode(self::PNG, true);

        $firstPath = app(StoreProductImage::class)->handle($product, $png);
        $secondPath = app(StoreProductImage::class)->handle($product->fresh(), $png);

        $this->assertNotSame($firstPath, $secondPath);
        $this->assertSame($secondPath, $product->fresh()->image_path);
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        $this->assertSame('/storage/'.$secondPath, $product->fresh()->imageUrl());
    }

    public function test_rejects_a_file_that_is_not_a_photo(): void
    {
        Storage::fake('public');

        $vendor = Vendor::factory()->create();
        $product = app(TenantContext::class)->run($vendor, fn (): Product => Product::factory()->for($vendor)->create());

        $this->expectException(InvalidArgumentException::class);

        app(StoreProductImage::class)->handle($product, 'not-an-image');
    }
}

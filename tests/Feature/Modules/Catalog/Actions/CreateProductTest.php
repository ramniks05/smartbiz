<?php

namespace Tests\Feature\Modules\Catalog\Actions;

use App\Modules\Catalog\Actions\CreateProduct;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreateProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_product_with_template_properties_and_drops_undeclared_keys(): void
    {
        $vendor = Vendor::factory()->create();

        $product = app(CreateProduct::class)->handle($vendor, [
            'name' => 'Rajma Chawal',
            'price_paise' => 9000,
            'properties' => ['food_preference' => 'veg', 'spice_level' => 'medium', 'secret' => 'x'],
        ]);

        $this->assertSame($vendor->id, $product->vendor_id);
        $this->assertSame(ProductStatus::Active, $product->status);
        $this->assertEquals(['food_preference' => 'veg', 'spice_level' => 'medium'], $product->fresh()->properties);
    }

    public function test_rejects_a_dish_without_food_preference(): void
    {
        $vendor = Vendor::factory()->create();

        try {
            app(CreateProduct::class)->handle($vendor, ['name' => 'Thali', 'price_paise' => 10000]);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('food_preference', $exception->errors());
        }
    }

    public function test_rejects_a_property_value_outside_the_allowed_options(): void
    {
        $vendor = Vendor::factory()->create();

        $this->expectException(ValidationException::class);

        app(CreateProduct::class)->handle($vendor, [
            'name' => 'Thali',
            'price_paise' => 10000,
            'properties' => ['food_preference' => 'carnivore'],
        ]);
    }
}

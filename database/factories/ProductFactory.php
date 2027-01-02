<?php

namespace Database\Factories;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'name' => fake()->randomElement(['Veg Thali', 'Rajma Chawal', 'Paneer Thali', 'Dal Makhani', 'Chole Bhature']),
            'price_paise' => fake()->numberBetween(50, 300) * 100,
            'status' => ProductStatus::Active,
            'properties' => ['food_preference' => 'veg'],
        ];
    }

    public function service(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'Stitching',
            'price_paise' => 49900,
            'properties' => ['kind' => 'service'],
        ]);
    }
}

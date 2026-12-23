<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogCategory>
 */
class CatalogCategoryFactory extends Factory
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
            'name' => fake()->unique()->randomElement(['Breakfast', 'Lunch', 'Dinner', 'Snacks', 'Beverages', 'Desserts']).' '.fake()->unique()->numberBetween(1, 9999),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}

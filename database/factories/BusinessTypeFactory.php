<?php

namespace Database\Factories;

use App\Modules\BusinessTemplate\Models\BusinessType;
use App\Modules\BusinessTemplate\Templates\Boutique\BoutiqueTemplate;
use App\Modules\BusinessTemplate\Templates\CloudKitchen\CloudKitchenTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessType>
 */
class BusinessTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'current_version' => 1,
            'is_active' => true,
        ];
    }

    public function cloudKitchen(): static
    {
        return $this->state(fn (array $attributes) => [
            'code' => CloudKitchenTemplate::CODE,
            'name' => 'Cloud Kitchen',
        ]);
    }

    public function boutique(): static
    {
        return $this->state(fn (array $attributes) => [
            'code' => BoutiqueTemplate::CODE,
            'name' => 'Boutique',
        ]);
    }
}

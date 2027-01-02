<?php

namespace Database\Factories;

use App\Modules\Ordering\Models\Customer;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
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
            'phone_number' => '91'.fake()->unique()->numerify('9#########'),
            'name' => fake()->firstName(),
            'preferred_language' => 'hi',
            'last_message_at' => now(),
        ];
    }
}

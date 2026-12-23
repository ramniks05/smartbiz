<?php

namespace Database\Factories;

use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorMember>
 */
class VendorMemberFactory extends Factory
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
            'name' => fake()->name(),
            'phone_number' => '91'.fake()->unique()->numerify('9#########'),
            'role' => VendorMemberRole::Staff,
            'verified_at' => now(),
            'is_active' => true,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => VendorMemberRole::Owner,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'verified_at' => null,
        ]);
    }
}

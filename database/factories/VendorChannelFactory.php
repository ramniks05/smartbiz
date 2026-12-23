<?php

namespace Database\Factories;

use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorChannel>
 */
class VendorChannelFactory extends Factory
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
            'type' => ChannelType::Central,
            'is_active' => true,
        ];
    }

    public function dedicated(?string $phoneNumberId = null): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => ChannelType::Dedicated,
            'whatsapp_phone_number_id' => $phoneNumberId ?? fake()->unique()->numerify('1##############'),
            'display_phone_number' => '91'.fake()->numerify('9#########'),
            'portal_vendor_reference' => (string) fake()->numberBetween(1, 99999),
        ]);
    }
}

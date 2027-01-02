<?php

namespace Database\Factories;

use App\Modules\BusinessTemplate\Models\BusinessType;
use App\Modules\BusinessTemplate\Templates\Boutique\BoutiqueTemplate;
use App\Modules\BusinessTemplate\Templates\CloudKitchen\CloudKitchenTemplate;
use App\Modules\Vendor\Enums\VendorStatus;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_name' => fake()->company().' Kitchen',
            'business_type_id' => fn (): int => BusinessType::where('code', CloudKitchenTemplate::CODE)->value('id')
                ?? BusinessType::factory()->cloudKitchen()->create()->id,
            'template_version' => 1,
            'owner_name' => fake()->name(),
            'contact_phone' => '91'.fake()->unique()->numerify('9#########'),
            'city' => fake()->city(),
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => VendorStatus::Active,
            'settings' => [],
            'activated_at' => now(),
        ];
    }

    public function boutique(): static
    {
        return $this->state(fn (array $attributes) => [
            'business_name' => fake()->company().' Boutique',
            'business_type_id' => BusinessType::where('code', BoutiqueTemplate::CODE)->value('id')
                ?? BusinessType::factory()->boutique()->create()->id,
            'settings' => ['pickup_enabled' => true, 'delivery_enabled' => true, 'delivery_fee_paise' => 5000],
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VendorStatus::Suspended,
        ]);
    }
}

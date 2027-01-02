<?php

namespace Tests\Feature\Filament\Resources\Vendors\Pages;

use App\Filament\Resources\Vendors\Pages\EditVendor;
use App\Models\User;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EditVendorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->platformAdmin()->create());
    }

    public function test_admin_saves_instagram_and_facebook_profile_links(): void
    {
        $vendor = Vendor::factory()->boutique()->create([
            'settings' => ['pickup_enabled' => true, 'delivery_fee_paise' => 5000],
        ]);

        Livewire::test(EditVendor::class, ['record' => $vendor->getRouteKey()])
            ->fillForm([
                'business_name' => $vendor->business_name,
                'status' => $vendor->status,
                'owner_name' => $vendor->owner_name,
                'contact_phone' => $vendor->contact_phone,
                'settings.instagram_url' => '@meeraboutique',
                'settings.facebook_url' => 'facebook.com/meeraboutique',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $vendor->refresh();
        $this->assertSame('https://instagram.com/meeraboutique', $vendor->settings['instagram_url']);
        $this->assertSame('https://facebook.com/meeraboutique', $vendor->settings['facebook_url']);
        $this->assertSame(5000, $vendor->settings['delivery_fee_paise']);
        $this->assertTrue($vendor->settings['pickup_enabled']);
    }

    public function test_admin_cannot_save_a_non_instagram_profile_link(): void
    {
        $vendor = Vendor::factory()->boutique()->create();

        Livewire::test(EditVendor::class, ['record' => $vendor->getRouteKey()])
            ->fillForm([
                'business_name' => $vendor->business_name,
                'status' => $vendor->status,
                'owner_name' => $vendor->owner_name,
                'contact_phone' => $vendor->contact_phone,
                'settings.instagram_url' => 'https://example.com/not-instagram',
            ])
            ->call('save')
            ->assertHasFormErrors(['settings.instagram_url']);

        $this->assertArrayNotHasKey('instagram_url', $vendor->fresh()->settings ?? []);
    }
}

<?php

namespace Tests\Feature\Filament\Resources\Vendors\Pages;

use App\Filament\Resources\Vendors\Pages\CreateVendor;
use App\Models\User;
use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CreateVendorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(SyncBusinessTemplates::class)->handle();

        $this->actingAs(User::factory()->platformAdmin()->create());
    }

    public function test_admin_registers_a_vendor_with_shop_code_owner_and_central_channel(): void
    {
        Livewire::test(CreateVendor::class)
            ->fillForm([
                'business_name' => 'Tasty Box',
                'business_type_code' => 'cloud_kitchen',
                'owner_name' => 'Ravi Kumar',
                'owner_phone' => '9876543210',
                'city' => 'Pune',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $vendor = Vendor::sole();
        $this->assertSame('Tasty Box', $vendor->business_name);
        $this->assertStringStartsWith('DC', $vendor->shop_code);
        $this->assertSame('919876543210', $vendor->members()->sole()->phone_number);
        $this->assertSame(1, $vendor->channels()->count());
    }

    public function test_requires_business_type_and_owner_phone(): void
    {
        Livewire::test(CreateVendor::class)
            ->fillForm([
                'business_name' => 'Tasty Box',
                'owner_name' => 'Ravi Kumar',
            ])
            ->call('create')
            ->assertHasFormErrors(['business_type_code' => 'required', 'owner_phone' => 'required']);

        $this->assertSame(0, Vendor::count());
    }
}

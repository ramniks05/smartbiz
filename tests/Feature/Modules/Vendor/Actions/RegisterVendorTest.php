<?php

namespace Tests\Feature\Modules\Vendor\Actions;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Vendor\Actions\RegisterVendor;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Enums\VendorStatus;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RegisterVendorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(SyncBusinessTemplates::class)->handle();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registrationData(array $overrides = []): array
    {
        return [
            'business_name' => 'Tasty Box',
            'business_type_code' => 'cloud_kitchen',
            'owner_name' => 'Ravi Kumar',
            'owner_phone' => '98765 43210',
            ...$overrides,
        ];
    }

    public function test_registers_an_active_vendor_with_sequential_shop_codes(): void
    {
        $first = app(RegisterVendor::class)->handle($this->registrationData());
        $second = app(RegisterVendor::class)->handle($this->registrationData(['owner_phone' => '9876500000']));

        $this->assertMatchesRegularExpression('/^DC\d{4,}$/', $first->shop_code);
        $this->assertSame((int) substr($first->shop_code, 2) + 1, (int) substr($second->shop_code, 2));
        $this->assertSame(VendorStatus::Active, $first->status);
        $this->assertSame(1, $first->template_version);
    }

    public function test_creates_a_verified_owner_and_a_central_channel(): void
    {
        $vendor = app(RegisterVendor::class)->handle($this->registrationData());

        $owner = $vendor->members()->sole();
        $this->assertSame(VendorMemberRole::Owner, $owner->role);
        $this->assertSame('919876543210', $owner->phone_number);
        $this->assertTrue($owner->isVerified());

        $channel = $vendor->channels()->sole();
        $this->assertSame(ChannelType::Central, $channel->type);
        $this->assertTrue($channel->is_active);
    }

    public function test_fills_template_defaults_and_drops_undeclared_settings(): void
    {
        $vendor = app(RegisterVendor::class)->handle($this->registrationData([
            'settings' => ['delivery_enabled' => true, 'is_admin' => true],
        ]));

        $this->assertSame('manual', $vendor->settings['order_acceptance_mode']);
        $this->assertSame(30, $vendor->settings['default_preparation_minutes']);
        $this->assertTrue($vendor->settings['delivery_enabled']);
        $this->assertArrayNotHasKey('is_admin', $vendor->settings);
    }

    public function test_rejects_settings_that_violate_the_template(): void
    {
        $this->expectException(ValidationException::class);

        app(RegisterVendor::class)->handle($this->registrationData([
            'settings' => ['order_acceptance_mode' => 'sometimes'],
        ]));
    }

    public function test_rejects_an_unknown_business_type(): void
    {
        $this->expectException(ModelNotFoundException::class);

        app(RegisterVendor::class)->handle($this->registrationData(['business_type_code' => 'spaceship']));
    }

    public function test_records_an_audit_log_entry(): void
    {
        $vendor = app(RegisterVendor::class)->handle($this->registrationData());

        $log = AuditLog::sole();
        $this->assertSame('vendor.registered', $log->action);
        $this->assertSame($vendor->id, $log->vendor_id);
        $this->assertSame($vendor->shop_code, $log->metadata['shop_code']);
    }
}

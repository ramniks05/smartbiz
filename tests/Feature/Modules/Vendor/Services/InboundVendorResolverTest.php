<?php

namespace Tests\Feature\Modules\Vendor\Services;

use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Services\InboundVendorResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboundVendorResolverTest extends TestCase
{
    use RefreshDatabase;

    private const CENTRAL_NUMBER_ID = '100000000000001';

    private InboundVendorResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        config(['smartbiz.whatsapp.central_phone_number_id' => self::CENTRAL_NUMBER_ID]);

        $this->resolver = app(InboundVendorResolver::class);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->forget();

        parent::tearDown();
    }

    private function centralVendor(?Vendor $vendor = null): Vendor
    {
        $vendor ??= Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->create();

        return $vendor;
    }

    public function test_central_number_with_a_shop_code_resolves_that_vendor(): void
    {
        $vendor = $this->centralVendor();

        $resolution = $this->resolver->resolve(self::CENTRAL_NUMBER_ID, 'Hi, menu dikhao '.strtolower($vendor->shop_code));

        $this->assertSame(ChannelType::Central, $resolution->channel);
        $this->assertTrue($resolution->vendor->is($vendor));
        $this->assertFalse($resolution->requiresShopSelection());
    }

    public function test_central_number_without_a_shop_code_requires_shop_selection(): void
    {
        $this->centralVendor();

        $resolution = $this->resolver->resolve(self::CENTRAL_NUMBER_ID, 'Hi, I want to order food');

        $this->assertSame(ChannelType::Central, $resolution->channel);
        $this->assertTrue($resolution->requiresShopSelection());
    }

    public function test_central_number_with_an_unknown_shop_code_requires_shop_selection(): void
    {
        $resolution = $this->resolver->resolve(self::CENTRAL_NUMBER_ID, 'DC999999');

        $this->assertTrue($resolution->requiresShopSelection());
    }

    public function test_central_number_does_not_resolve_a_suspended_vendor(): void
    {
        $vendor = $this->centralVendor(Vendor::factory()->suspended()->create());

        $resolution = $this->resolver->resolve(self::CENTRAL_NUMBER_ID, $vendor->shop_code);

        $this->assertTrue($resolution->requiresShopSelection());
    }

    public function test_central_number_does_not_resolve_a_vendor_without_a_central_channel(): void
    {
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->dedicated()->create();

        $resolution = $this->resolver->resolve(self::CENTRAL_NUMBER_ID, $vendor->shop_code);

        $this->assertTrue($resolution->requiresShopSelection());
    }

    public function test_dedicated_number_resolves_its_vendor_without_a_shop_code(): void
    {
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->dedicated('200000000000002')->create();

        $resolution = $this->resolver->resolve('200000000000002', 'Hello');

        $this->assertSame(ChannelType::Dedicated, $resolution->channel);
        $this->assertTrue($resolution->vendor->is($vendor));
    }

    public function test_inactive_dedicated_channel_is_not_resolved(): void
    {
        VendorChannel::factory()->dedicated('200000000000002')->create(['is_active' => false]);

        $this->assertNull($this->resolver->resolve('200000000000002', 'Hello'));
    }

    public function test_unknown_receiving_number_is_not_resolved(): void
    {
        $this->assertNull($this->resolver->resolve('999999999999999', 'Hello'));
    }

    public function test_resolves_across_vendors_while_another_tenant_is_active(): void
    {
        $otherVendor = Vendor::factory()->create();
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->dedicated('200000000000002')->create();
        $this->centralVendor($vendor);

        app(TenantContext::class)->set($otherVendor);

        $this->assertTrue($this->resolver->resolve('200000000000002')->vendor->is($vendor));
        $this->assertTrue($this->resolver->resolve(self::CENTRAL_NUMBER_ID, $vendor->shop_code)->vendor->is($vendor));
    }
}

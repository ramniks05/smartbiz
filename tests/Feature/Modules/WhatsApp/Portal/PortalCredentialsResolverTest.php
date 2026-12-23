<?php

namespace Tests\Feature\Modules\WhatsApp\Portal;

use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\WhatsApp\Exceptions\PortalNotConfiguredException;
use App\Modules\WhatsApp\Portal\PortalCredentialsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortalCredentialsResolverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
    }

    public function test_central_channel_sends_from_the_central_portal_account(): void
    {
        $channel = VendorChannel::factory()->create();

        config(['smartbiz.whatsapp.central_phone_number_id' => '100000000000001']);

        $credentials = app(PortalCredentialsResolver::class)->forChannel($channel);

        $this->assertSame('central-uid', $credentials->vendorUid);
        $this->assertSame('central-token', $credentials->apiToken);
        $this->assertSame('100000000000001', $credentials->fromPhoneNumberId);
    }

    public function test_dedicated_channel_sends_from_the_vendors_own_portal_account_and_number(): void
    {
        $channel = VendorChannel::factory()->dedicated('200000000000002')->create([
            'portal_vendor_reference' => 'vendor-own-uid',
            'portal_api_token' => 'vendor-own-token',
        ]);

        $credentials = app(PortalCredentialsResolver::class)->forChannel($channel->fresh());

        $this->assertSame('vendor-own-uid', $credentials->vendorUid);
        $this->assertSame('vendor-own-token', $credentials->apiToken);
        $this->assertSame('200000000000002', $credentials->fromPhoneNumberId);
    }

    public function test_dedicated_channel_token_is_encrypted_at_rest_and_hidden_from_serialization(): void
    {
        $channel = VendorChannel::factory()->dedicated()->create(['portal_api_token' => 'vendor-own-token']);

        $storedValue = DB::table('vendor_channels')->where('id', $channel->id)->value('portal_api_token');

        $this->assertNotSame('vendor-own-token', $storedValue);
        $this->assertArrayNotHasKey('portal_api_token', $channel->toArray());
    }

    public function test_dedicated_channel_without_a_token_throws(): void
    {
        $channel = VendorChannel::factory()->dedicated()->create(['portal_api_token' => null]);

        $this->expectException(PortalNotConfiguredException::class);

        app(PortalCredentialsResolver::class)->forChannel($channel);
    }

    public function test_missing_central_configuration_throws(): void
    {
        config(['smartbiz.portal.api_token' => null]);

        $this->expectException(PortalNotConfiguredException::class);

        app(PortalCredentialsResolver::class)->central();
    }
}

<?php

namespace Tests\Feature\Modules\Assistant\Jobs;

use App\Modules\Assistant\Jobs\AskForDishPhoto;
use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AskForDishPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '917903152429';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);
    }

    public function test_asks_a_kitchen_owner_for_the_dish_name(): void
    {
        $vendor = $this->shop();

        AskForDishPhoto::dispatchSync($this->event($vendor, 'photo'));

        Http::assertSent(fn ($request): bool => str_contains((string) ($request['message_body'] ?? ''), 'Kis dish ki photo lagani hai?')
            && str_contains((string) ($request['message_body'] ?? ''), 'Paneer Tikka ki photo'));
    }

    public function test_asks_a_boutique_owner_for_the_product_name(): void
    {
        $vendor = $this->shop(boutique: true);

        AskForDishPhoto::dispatchSync($this->event($vendor, 'photo'));

        Http::assertSent(fn ($request): bool => str_contains((string) ($request['message_body'] ?? ''), 'Kis product ki photo lagani hai?')
            && str_contains((string) ($request['message_body'] ?? ''), 'Cotton Kurti ki photo')
            && ! str_contains((string) ($request['message_body'] ?? ''), 'dish'));
    }

    public function test_tells_a_boutique_owner_when_the_product_is_missing(): void
    {
        $vendor = $this->shop(boutique: true);

        AskForDishPhoto::dispatchSync($this->event($vendor, 'Missing Kurti ki photo'));

        Http::assertSent(fn ($request): bool => str_contains((string) ($request['message_body'] ?? ''), 'Product mein *Missing Kurti* nahi mila'));
    }

    private function shop(bool $boutique = false): Vendor
    {
        $vendor = $boutique
            ? Vendor::factory()->boutique()->create()
            : Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->create();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
        app(TenantContext::class)->run($vendor, fn (): Product => Product::factory()->for($vendor)->create([
            'name' => $boutique ? 'Cotton Kurti' : 'Paneer Tikka',
        ]));

        return $vendor;
    }

    private function event(Vendor $vendor, string $body): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => self::OWNER_PHONE,
            'body' => $body,
            'payload' => [],
            'vendor_id' => $vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]);
    }
}

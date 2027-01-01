<?php

namespace Tests\Feature\Modules\Assistant\Jobs;

use App\Modules\Assistant\Jobs\AskForDishPhoto;
use App\Modules\Assistant\Jobs\AttachDishPhoto;
use App\Modules\Assistant\Services\DishPhotoLookup;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\DishPhotoRequest;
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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachDishPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '917903152429';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private Vendor $vendor;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']]),
            'media.test/*' => Http::response(base64_decode(self::PNG, true), 200, ['Content-Type' => 'image/png']),
        ]);

        $this->vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
        $this->product = app(TenantContext::class)->run($this->vendor, fn (): Product => Product::factory()->for($this->vendor)->create(['name' => 'Paneer Tikka']));
    }

    private function event(?string $body = null, ?array $media = null): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => self::OWNER_PHONE,
            'body' => $body,
            'media' => $media,
            'payload' => [],
            'vendor_id' => $this->vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]);
    }

    public function test_asks_for_the_photo_then_saves_it_on_an_existing_dish(): void
    {
        AskForDishPhoto::dispatchSync($this->event('Paneer Tikka ki photo'));

        $this->assertSame($this->product->id, app(DishPhotoRequest::class)->pendingProductId($this->vendor->id, self::OWNER_PHONE));

        AttachDishPhoto::dispatchSync($this->event(media: ['type' => 'image', 'link' => 'https://media.test/dish.png', 'mime_type' => 'image/png']));

        $this->product->refresh();
        $this->assertNotNull($this->product->image_path);
        Storage::disk('public')->assertExists($this->product->image_path);
        $this->assertNull(app(DishPhotoRequest::class)->pendingProductId($this->vendor->id, self::OWNER_PHONE));
        Http::assertSent(fn ($request): bool => str_contains((string) ($request['message_body'] ?? ''), 'Paneer Tikka')
            && str_contains((string) ($request['message_body'] ?? ''), 'photo lag gayi'));
    }

    public function test_replaces_the_photo_when_the_caption_names_the_dish(): void
    {
        $this->product->update(['image_path' => 'products/old.png']);
        Storage::disk('public')->put('products/old.png', 'old');

        AttachDishPhoto::dispatchSync($this->event('Paneer Tikka', ['type' => 'image', 'link' => 'https://media.test/dish.png', 'mime_type' => 'image/png']));

        $this->product->refresh();
        $this->assertNotSame('products/old.png', $this->product->image_path);
        Storage::disk('public')->assertMissing('products/old.png');
        Http::assertSent(fn ($request): bool => str_contains((string) ($request['message_body'] ?? ''), 'photo update ho gayi'));
    }

    public function test_a_plain_menu_photo_is_not_treated_as_a_dish_photo(): void
    {
        $event = $this->event(media: ['type' => 'image', 'link' => 'https://media.test/menu.jpg', 'mime_type' => 'image/jpeg']);

        $this->assertFalse(AttachDishPhoto::shouldAttach($event, app(DishPhotoRequest::class), app(DishPhotoLookup::class)));
    }
}

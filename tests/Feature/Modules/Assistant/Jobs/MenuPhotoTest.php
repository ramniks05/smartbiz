<?php

namespace Tests\Feature\Modules\Assistant\Jobs;

use App\Modules\Assistant\Agents\MenuReader;
use App\Modules\Assistant\Jobs\HandleMenuPhotoDraft;
use App\Modules\Assistant\Jobs\ReadMenuPhoto;
use App\Modules\Assistant\Services\MenuPhotoDraft;
use App\Modules\Catalog\Models\CatalogCategory;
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
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Prompts\AgentPrompt;
use Tests\TestCase;

class MenuPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '918851613806';

    private const PHOTO_URL = 'https://media.test/menu.jpg';

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']]),
            'media.test/*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $this->vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
    }

    private function event(?string $body = null, ?array $media = null, string $phoneNumber = self::OWNER_PHONE): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => $phoneNumber,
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

    private function sendPhoto(string $phoneNumber = self::OWNER_PHONE, string $url = self::PHOTO_URL): void
    {
        ReadMenuPhoto::dispatchSync($this->event(media: ['type' => 'image', 'link' => $url, 'mime_type' => 'image/jpeg'], phoneNumber: $phoneNumber));
    }

    private function tap(string $button): void
    {
        HandleMenuPhotoDraft::dispatchSync($this->event($button), $button);
    }

    /**
     * @return array<string, mixed>
     */
    private function breakfastPage(): array
    {
        return ['is_menu' => true, 'sections' => [
            ['section' => 'Breakfast', 'items' => [
                ['name' => 'Veg Poha', 'price_rupees' => 120, 'description' => '', 'food_preference' => 'veg'],
                ['name' => 'Bread Omelette', 'price_rupees' => 80, 'description' => '', 'food_preference' => 'egg'],
                ['name' => 'Unpriced Special', 'price_rupees' => 0, 'description' => '', 'food_preference' => 'veg'],
            ]],
        ]];
    }

    public function test_reads_the_photo_and_asks_before_adding_anything(): void
    {
        MenuReader::fake([$this->breakfastPage()]);

        $this->sendPhoto();

        MenuReader::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->first() instanceof Base64Image
            && $prompt->attachments->first()->base64 === base64_encode('jpeg-bytes'));
        Http::assertSent(fn (Request $request): bool => ($request['buttons'] ?? null) === ['1' => MenuPhotoDraft::CONFIRM, '2' => MenuPhotoDraft::DISCARD]
            && str_contains($request['body_text'], '🟢 Veg Poha – ₹120')
            && str_contains($request['body_text'], '🟡 Bread Omelette – ₹80')
            && str_contains($request['body_text'], '2 items, 1 sections')
            && ! str_contains($request['body_text'], 'Unpriced Special'));
        $this->assertSame(0, Product::withoutGlobalScopes()->count());
    }

    public function test_a_second_page_joins_the_draft_and_confirming_adds_the_whole_menu(): void
    {
        MenuReader::fake([
            $this->breakfastPage(),
            ['is_menu' => true, 'sections' => [
                ['section' => 'Thali', 'items' => [['name' => 'Veg Thali', 'price_rupees' => 180, 'description' => 'Dal + Sabzi + 4 Roti', 'food_preference' => 'veg']]],
            ]],
        ]);

        $this->sendPhoto();
        $this->sendPhoto();
        $this->tap(MenuPhotoDraft::CONFIRM);

        $products = app(TenantContext::class)->run($this->vendor, fn () => Product::query()->with('category')->inMenuOrder()->get());
        $this->assertSame(['Veg Poha', 'Bread Omelette', 'Veg Thali'], $products->pluck('name')->all());
        $this->assertSame(['Breakfast', 'Breakfast', 'Thali'], $products->pluck('category.name')->all());
        $this->assertSame(['food_preference' => 'egg'], $products[1]->properties);
        $this->assertSame('Dal + Sabzi + 4 Roti', $products[2]->description);
        Http::assertSent(fn (Request $request): bool => str_contains(($request['message_body'] ?? ''), 'Menu add ho gaya')
            && str_contains(($request['message_body'] ?? ''), '3 naye items'));
        $this->assertNull(app(MenuPhotoDraft::class)->get($this->vendor->id, self::OWNER_PHONE));
    }

    public function test_dropping_the_draft_adds_nothing(): void
    {
        MenuReader::fake([$this->breakfastPage()]);

        $this->sendPhoto();
        $this->tap(MenuPhotoDraft::DISCARD);
        $this->tap(MenuPhotoDraft::CONFIRM);

        $this->assertSame(0, Product::withoutGlobalScopes()->count());
        $this->assertSame(0, CatalogCategory::withoutGlobalScopes()->count());
        Http::assertSent(fn (Request $request): bool => str_contains(($request['message_body'] ?? ''), 'Koi menu photo pending nahi hai'));
    }

    public function test_a_photo_that_is_not_a_menu_gets_a_hint(): void
    {
        MenuReader::fake([['is_menu' => false, 'sections' => []]]);

        $this->sendPhoto();

        Http::assertSent(fn (Request $request): bool => str_contains(($request['message_body'] ?? ''), 'item aur price nahi mile'));
        $this->assertNull(app(MenuPhotoDraft::class)->get($this->vendor->id, self::OWNER_PHONE));
    }

    public function test_an_unreadable_photo_gets_an_apology(): void
    {
        Http::fake(['expired.test/*' => Http::response('', 404)]);
        MenuReader::fake();

        $this->sendPhoto(url: 'https://expired.test/menu.jpg');

        MenuReader::assertNeverPrompted();
        Http::assertSent(fn (Request $request): bool => ($request['message_body'] ?? null) === ReadMenuPhoto::FAILED_REPLY);
    }

    public function test_a_boutique_photo_asks_to_add_products(): void
    {
        $this->vendor = Vendor::factory()->boutique()->create();
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
        MenuReader::fake([['is_menu' => true, 'sections' => [
            ['section' => 'Kurtis', 'items' => [
                ['name' => 'Cotton Kurti', 'price_rupees' => 1299, 'description' => '', 'fabric' => 'Cotton', 'color' => 'Maroon', 'occasion' => 'casual'],
            ]],
        ]]]);

        $this->sendPhoto();
        $this->tap(MenuPhotoDraft::CONFIRM_PRODUCT);

        Http::assertSent(fn (Request $request): bool => ($request['buttons'] ?? null) === ['1' => MenuPhotoDraft::CONFIRM_PRODUCT, '2' => MenuPhotoDraft::DISCARD]
            && str_contains($request['body_text'], 'Photo se mila product')
            && str_contains($request['body_text'], 'Product add karo'));
        Http::assertSent(fn (Request $request): bool => str_contains(($request['message_body'] ?? ''), 'Product add ho gaya')
            && str_contains(($request['message_body'] ?? ''), '👗 Product chuniye'));
        $this->assertSame(['Cotton Kurti'], app(TenantContext::class)->run($this->vendor, fn () => Product::query()->pluck('name')->all()));
    }

    public function test_ignores_photos_from_people_who_are_not_shop_staff(): void
    {
        MenuReader::fake();

        $this->sendPhoto('919999999999');

        MenuReader::assertNeverPrompted();
        Http::assertNothingSent();
    }
}

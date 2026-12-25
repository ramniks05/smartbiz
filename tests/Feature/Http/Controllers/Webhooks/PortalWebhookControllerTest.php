<?php

namespace Tests\Feature\Http\Controllers\Webhooks;

use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Jobs\ProcessInboundEvent;
use App\Modules\WhatsApp\Models\InboundEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PortalWebhookControllerTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-webhook-secret';

    private const CENTRAL_NUMBER_ID = '100000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.webhook_secret' => self::SECRET,
            'smartbiz.portal.webhook_relay_url' => null,
            'smartbiz.whatsapp.central_phone_number_id' => self::CENTRAL_NUMBER_ID,
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $metaValue
     * @return array<string, mixed>
     */
    private function delivery(array $message = [], array $metaValue = []): array
    {
        return [
            'contact' => [
                'status' => 'existing',
                'phone_number' => '917903152429',
                'uid' => 'contact-uid-1',
                'first_name' => 'Asha',
                'last_name' => 'Verma',
            ],
            'message' => [
                'whatsapp_business_phone_number_id' => self::CENTRAL_NUMBER_ID,
                'whatsapp_message_id' => 'wamid.incoming-1',
                'replied_to_whatsapp_message_id' => null,
                'is_new_message' => true,
                'body' => 'Hi',
                'status' => null,
                'media' => null,
                ...$message,
            ],
            'whatsapp_webhook_payload' => ['entry' => [['changes' => [['value' => $metaValue]]]]],
        ];
    }

    private function webhookUrl(string $secret = self::SECRET): string
    {
        return route('webhooks.portal', ['secret' => $secret]);
    }

    public function test_stores_an_incoming_message_and_queues_it_for_routing(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), $this->delivery())
            ->assertOk()
            ->assertJson(['status' => 'received']);

        $event = InboundEvent::sole();
        $this->assertSame(InboundEventType::Message, $event->event_type);
        $this->assertSame('917903152429', $event->sender_phone_number);
        $this->assertSame('Asha Verma', $event->sender_name);
        $this->assertSame('Hi', $event->body);
        $this->assertSame(self::CENTRAL_NUMBER_ID, $event->receiving_phone_number_id);
        Queue::assertPushed(ProcessInboundEvent::class, fn (ProcessInboundEvent $job): bool => $job->event->is($event));
    }

    public function test_returns_404_and_stores_nothing_for_a_wrong_secret(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl('wrong-secret'), $this->delivery())->assertNotFound();

        $this->assertSame(0, InboundEvent::count());
        Queue::assertNothingPushed();
    }

    public function test_returns_404_when_no_secret_is_configured(): void
    {
        config(['smartbiz.portal.webhook_secret' => null]);

        $this->postJson($this->webhookUrl('anything'), $this->delivery())->assertNotFound();

        $this->assertSame(0, InboundEvent::count());
    }

    public function test_stores_and_processes_a_redelivered_message_only_once(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), $this->delivery())->assertOk();
        $this->postJson($this->webhookUrl(), $this->delivery())->assertOk();

        $this->assertSame(1, InboundEvent::count());
        Queue::assertPushed(ProcessInboundEvent::class, 1);
    }

    public function test_captures_the_id_of_a_tapped_list_row(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), $this->delivery(
            ['body' => 'Rajma Chawal'],
            ['messages' => [['type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'product:12', 'title' => 'Rajma Chawal']]]]],
        ))->assertOk();

        $this->assertSame('product:12', InboundEvent::sole()->interactive_reply_id);
    }

    public function test_uses_the_tapped_button_title_when_the_portal_sends_no_text(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), $this->delivery(
            ['body' => null],
            ['messages' => [['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => '1', 'title' => '✅ Accept #12']]]]],
        ))->assertOk();

        $this->assertSame('✅ Accept #12', InboundEvent::sole()->body);
    }

    public function test_reads_the_swiped_message_from_the_meta_payload_when_the_portal_omits_it(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), $this->delivery(
            ['body' => '10 min', 'replied_to_whatsapp_message_id' => null],
            ['messages' => [['type' => 'text', 'context' => ['id' => 'wamid.note-8']]]],
        ))->assertOk();

        $this->assertSame('wamid.note-8', InboundEvent::sole()->replied_to_message_id);
    }

    public function test_stores_media_details_of_an_image_message(): void
    {
        Queue::fake();
        $media = ['type' => 'image', 'link' => 'https://portal.test/media/menu.jpg', 'caption' => null, 'mime_type' => 'image/jpeg'];

        $this->postJson($this->webhookUrl(), $this->delivery(['body' => null, 'media' => $media]))->assertOk();

        $this->assertEquals($media, InboundEvent::sole()->media);
    }

    public function test_stores_every_status_update_for_the_same_message(): void
    {
        Queue::fake();
        $statusUpdate = fn (string $status): array => $this->delivery([
            'whatsapp_message_id' => 'wamid.outgoing-1',
            'is_new_message' => false,
            'body' => null,
            'status' => $status,
        ]);

        $this->postJson($this->webhookUrl(), $statusUpdate('sent'))->assertOk();
        $this->postJson($this->webhookUrl(), $statusUpdate('delivered'))->assertOk();

        $this->assertEquals(['sent', 'delivered'], InboundEvent::orderBy('id')->pluck('delivery_status')->all());
        $this->assertSame(InboundEventType::Status, InboundEvent::first()->event_type);
    }

    public function test_ignores_a_delivery_without_a_message(): void
    {
        Queue::fake();

        $this->postJson($this->webhookUrl(), ['contact' => ['phone_number' => '917903152429']])->assertOk();

        $this->assertSame(0, InboundEvent::count());
    }

    public function test_relays_the_raw_delivery_to_the_previous_endpoint_when_configured(): void
    {
        Queue::fake();
        Http::fake(['previous.test/*' => Http::response('ok')]);
        config(['smartbiz.portal.webhook_relay_url' => 'https://previous.test/whatsapp-webhook/service']);
        $delivery = $this->delivery();

        $this->postJson($this->webhookUrl(), $delivery)->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://previous.test/whatsapp-webhook/service'
            && $request->method() === 'POST'
            && $request->hasHeader('Content-Type', 'application/json')
            && json_decode($request->body(), true) === $delivery);
        $this->assertSame(1, InboundEvent::count());
    }

    public function test_does_not_relay_when_no_previous_endpoint_is_configured(): void
    {
        Queue::fake();
        Http::fake();

        $this->postJson($this->webhookUrl(), $this->delivery())->assertOk();

        Http::assertNothingSent();
    }

    public function test_does_not_relay_a_delivery_with_a_wrong_secret(): void
    {
        Http::fake();
        config(['smartbiz.portal.webhook_relay_url' => 'https://previous.test/whatsapp-webhook/service']);

        $this->postJson($this->webhookUrl('wrong-secret'), $this->delivery())->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_still_records_the_message_when_the_relay_endpoint_is_down(): void
    {
        Queue::fake();
        Http::fake(['previous.test/*' => Http::response('error', 500)]);
        config(['smartbiz.portal.webhook_relay_url' => 'https://previous.test/whatsapp-webhook/service']);

        $this->postJson($this->webhookUrl(), $this->delivery())->assertOk();

        $this->assertSame(1, InboundEvent::count());
    }

    public function test_routes_a_customer_message_with_a_shop_code_to_that_shop(): void
    {
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->create();

        $this->postJson($this->webhookUrl(), $this->delivery(['body' => 'Hi '.$vendor->shop_code]))->assertOk();

        $event = InboundEvent::sole();
        $this->assertSame(RoutingOutcome::Routed, $event->routing_outcome);
        $this->assertSame($vendor->id, $event->vendor_id);
        $this->assertSame(SenderRole::Customer, $event->sender_role);
        $this->assertNotNull($event->processed_at);
    }
}

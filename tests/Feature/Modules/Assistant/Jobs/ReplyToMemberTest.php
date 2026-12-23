<?php

namespace Tests\Feature\Modules\Assistant\Jobs;

use App\Modules\Assistant\Agents\OwnerAssistant;
use App\Modules\Assistant\Jobs\ReplyToMember;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Prompts\AgentPrompt;
use RuntimeException;
use Tests\TestCase;

class ReplyToMemberTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '917903152429';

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

        $this->vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
    }

    private function memberMessage(string $body): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => self::OWNER_PHONE,
            'body' => $body,
            'payload' => [],
            'vendor_id' => $this->vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]);
    }

    private function fakePortalAccepts(): void
    {
        Http::fake(['portal.test/*' => Http::response([
            'result' => 'success',
            'data' => ['wamid' => 'wamid.reply-1', 'status' => 'accepted'],
        ])]);
    }

    public function test_sends_the_assistant_reply_to_the_member_and_records_it(): void
    {
        $this->fakePortalAccepts();
        OwnerAssistant::fake(['Aapke menu mein 4 dishes hain.']);
        $event = $this->memberMessage('Mera menu dikhao');

        ReplyToMember::dispatchSync($event);

        OwnerAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Mera menu dikhao');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/central-uid/contact/send-message')
            && $request['phone_number'] === self::OWNER_PHONE
            && $request['message_body'] === 'Aapke menu mein 4 dishes hain.');

        $outbound = OutboundMessage::sole();
        $this->assertSame($event->id, $outbound->inbound_event_id);
        $this->assertSame('wamid.reply-1', $outbound->whatsapp_message_id);
        $this->assertSame('accepted', $outbound->delivery_status);
    }

    public function test_converts_markdown_bold_to_whatsapp_bold(): void
    {
        $this->fakePortalAccepts();
        OwnerAssistant::fake(['Aapke business ka naam **Tasty Box** hai.']);

        ReplyToMember::dispatchSync($this->memberMessage('Mera business name kya hai?'));

        $this->assertSame('Aapke business ka naam *Tasty Box* hai.', OutboundMessage::sole()->body);
    }

    public function test_sends_a_fallback_reply_when_the_assistant_fails(): void
    {
        $this->fakePortalAccepts();
        OwnerAssistant::fake(fn () => throw new RuntimeException('Provider unavailable'));

        ReplyToMember::dispatchSync($this->memberMessage('Hi'));

        $this->assertSame(ReplyToMember::FALLBACK_REPLY, OutboundMessage::sole()->body);
    }

    public function test_retries_once_when_the_ai_provider_connection_stalls(): void
    {
        $this->fakePortalAccepts();
        $attempts = 0;
        OwnerAssistant::fake(function () use (&$attempts): string {
            $attempts++;

            if ($attempts === 1) {
                throw ProviderConnectionException::forProvider('gemini');
            }

            return 'Menu ready hai.';
        });

        ReplyToMember::dispatchSync($this->memberMessage('Menu dikhao'));

        $this->assertSame(2, $attempts);
        $this->assertSame('Menu ready hai.', OutboundMessage::sole()->body);
    }

    public function test_sends_the_fallback_after_the_ai_provider_connection_fails_twice(): void
    {
        $this->fakePortalAccepts();
        $attempts = 0;
        OwnerAssistant::fake(function () use (&$attempts): never {
            $attempts++;

            throw ProviderConnectionException::forProvider('gemini');
        });

        ReplyToMember::dispatchSync($this->memberMessage('Menu dikhao'));

        $this->assertSame(2, $attempts);
        $this->assertSame(ReplyToMember::FALLBACK_REPLY, OutboundMessage::sole()->body);
    }

    public function test_records_a_failed_delivery_when_the_portal_rejects_the_message(): void
    {
        Http::fake(['portal.test/*' => Http::response(['result' => 'failed', 'message' => 'Invalid Token'])]);
        OwnerAssistant::fake(['Done']);

        ReplyToMember::dispatchSync($this->memberMessage('Hi'));

        $outbound = OutboundMessage::sole();
        $this->assertSame('failed', $outbound->delivery_status);
        $this->assertNotNull($outbound->failed_reason);
    }

    public function test_does_not_reply_when_the_sender_is_no_longer_an_active_member(): void
    {
        OwnerAssistant::fake();
        VendorMember::withoutGlobalScopes()->where('phone_number', self::OWNER_PHONE)->update(['is_active' => false]);

        ReplyToMember::dispatchSync($this->memberMessage('Hi'));

        OwnerAssistant::assertNeverPrompted();
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_includes_the_earlier_conversation_in_the_prompt(): void
    {
        $this->fakePortalAccepts();
        OwnerAssistant::fake(['Ho gaya']);
        $earlier = $this->memberMessage('Rajma Chawal ka price kya hai?');
        OutboundMessage::create([
            'vendor_id' => $this->vendor->id,
            'inbound_event_id' => $earlier->id,
            'recipient_phone_number' => self::OWNER_PHONE,
            'body' => 'Rajma Chawal ₹80 ka hai.',
            'delivery_status' => 'read',
        ]);

        ReplyToMember::dispatchSync($this->memberMessage('Isko 90 kar do'));

        OwnerAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => array_map(
            fn ($message): string => $message->role->value.':'.$message->content,
            [...$prompt->agent->messages()],
        ) === ['user:Rajma Chawal ka price kya hai?', 'assistant:Rajma Chawal ₹80 ka hai.']);
    }
}

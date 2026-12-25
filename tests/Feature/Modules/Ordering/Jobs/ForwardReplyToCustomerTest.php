<?php

namespace Tests\Feature\Modules\Ordering\Jobs;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\ForwardReplyToCustomer;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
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
use Tests\TestCase;

class ForwardReplyToCustomerTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_PHONE = '918851613806';

    private Vendor $vendor;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'smartbiz.portal.base_url' => 'https://portal.test/api',
            'smartbiz.portal.vendor_uid' => 'central-uid',
            'smartbiz.portal.api_token' => 'central-token',
        ]);
        Http::preventStrayRequests();

        $this->vendor = Vendor::factory()->create(['business_name' => 'Komal Kitchen']);
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => '917903152429']);
        $this->order = Order::factory()->for($customer)->create(['order_number' => 8, 'customer_name' => 'Ramnik', 'status' => OrderStatus::Accepted]);

        OutboundMessage::create([
            'vendor_id' => $this->vendor->id,
            'order_id' => $this->order->id,
            'recipient_phone_number' => self::OWNER_PHONE,
            'body' => "💬 *Order #8 · Ramnik*\nKitna time lagega?",
            'whatsapp_message_id' => 'wamid.note-8',
            'delivery_status' => 'delivered',
        ]);
    }

    private function reply(string $text): InboundEvent
    {
        $event = InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => self::OWNER_PHONE,
            'replied_to_message_id' => 'wamid.note-8',
            'body' => $text,
            'payload' => [],
            'vendor_id' => $this->vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]);

        ForwardReplyToCustomer::dispatchSync($event);

        return $event;
    }

    public function test_sends_the_reply_to_that_orders_customer_and_confirms_to_the_owner(): void
    {
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $event = $this->reply('15 minute mein pahunch jayega');

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '917903152429'
            && $request['message_body'] === "🏪 *Komal Kitchen* · Order #8\n15 minute mein pahunch jayega");
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === self::OWNER_PHONE
            && $request['message_body'] === '✅ Ramnik ko bhej diya (Order #8).');
        $this->assertSame($this->order->id, $event->fresh()->order_id);
        $this->assertTrue(AuditLog::where('action', 'order.customer_messaged')->sole()->subject->is($this->order));
    }

    public function test_gives_the_customers_number_when_the_message_cannot_be_sent(): void
    {
        Http::fake([
            'portal.test/*' => Http::sequence()
                ->push(['result' => 'failed', 'message' => 'Outside the 24 hour window'], 422)
                ->push(['result' => 'success', 'data' => ['wamid' => 'wamid.ok', 'status' => 'accepted']]),
        ]);

        $this->reply('Order ready hai');

        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === self::OWNER_PHONE
            && str_contains($request['message_body'], 'Call kar lijiye: +917903152429'));
    }
}

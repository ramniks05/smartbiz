<?php

namespace Tests\Feature\Modules\Ordering\Jobs;

use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Jobs\WelcomeCustomer;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WelcomeCustomerTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER_PHONE = '917903152429';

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
        Http::fake(['portal.test/*' => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.welcome', 'status' => 'accepted']])]);

        $this->vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($this->vendor)->create();
    }

    private function customerMessage(): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => self::CUSTOMER_PHONE,
            'sender_name' => 'Ramnik',
            'body' => $this->vendor->shop_code.' menu',
            'payload' => [],
            'vendor_id' => $this->vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Customer,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]);
    }

    private function addDish(): void
    {
        app(TenantContext::class)->run($this->vendor, fn () => Product::factory()->for($this->vendor)->create());
    }

    public function test_sends_the_order_link_and_remembers_the_customer(): void
    {
        $this->addDish();
        $event = $this->customerMessage();

        WelcomeCustomer::dispatchSync($event);

        $customer = Customer::sole();
        $this->assertSame(self::CUSTOMER_PHONE, $customer->phone_number);
        $this->assertSame('Ramnik', $customer->name);
        $this->assertSame($this->vendor->id, $customer->vendor_id);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/central-uid/contact/send-interactive-message')
            && $request['phone_number'] === self::CUSTOMER_PHONE
            && $request['interactive_type'] === 'cta_url'
            && $request['cta_url']['display_text'] === 'Menu & Order'
            && str_contains($request['cta_url']['url'], '/order/'.$customer->id.'?')
            && str_contains($request['cta_url']['url'], 'signature=')
            && str_contains($request['body_text'], 'Neekita Cloud Kitchen'));
        $this->assertSame($event->id, OutboundMessage::sole()->inbound_event_id);
    }

    public function test_does_not_resend_the_link_within_the_cooldown(): void
    {
        $this->addDish();

        WelcomeCustomer::dispatchSync($this->customerMessage());
        WelcomeCustomer::dispatchSync($this->customerMessage());

        Http::assertSentCount(1);
    }

    public function test_tells_the_customer_when_the_shop_is_paused(): void
    {
        $this->addDish();
        $this->vendor->update(['is_accepting_orders' => false]);

        WelcomeCustomer::dispatchSync($this->customerMessage());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message')
            && str_contains($request['message_body'], 'abhi naye orders nahi le raha'));
    }

    public function test_tells_the_customer_when_the_menu_is_empty(): void
    {
        WelcomeCustomer::dispatchSync($this->customerMessage());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message')
            && str_contains($request['message_body'], 'menu abhi taiyaar ho raha hai'));
    }
}

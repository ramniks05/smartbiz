<?php

namespace Tests\Feature\Modules\Ordering\Jobs;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\BusinessTemplate\Actions\SyncBusinessTemplates;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\WelcomeCustomer;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Tenancy\TenantContext;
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
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);

        $this->vendor = Vendor::factory()->create(['business_name' => 'Neekita Cloud Kitchen']);
        VendorChannel::factory()->for($this->vendor)->create();
    }

    private function customerMessage(?string $body = null): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => self::CUSTOMER_PHONE,
            'sender_name' => 'Ramnik',
            'body' => $body ?? $this->vendor->shop_code.' menu',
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

    public function test_the_new_order_button_resends_the_link_within_the_cooldown(): void
    {
        $this->addDish();

        WelcomeCustomer::dispatchSync($this->customerMessage());
        WelcomeCustomer::dispatchSync($this->customerMessage('🛒 Naya order'));

        Http::assertSentCount(2);
    }

    public function test_the_english_new_order_button_resends_the_link_within_the_cooldown(): void
    {
        $this->addDish();

        WelcomeCustomer::dispatchSync($this->customerMessage('Hello, I want to order'));
        WelcomeCustomer::dispatchSync($this->customerMessage('🛒 New order'));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ($request['interactive_type'] ?? null) === 'cta_url'
            && str_contains($request['body_text'], 'Welcome to'));
    }

    public function test_the_order_status_button_answers_with_the_latest_order(): void
    {
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE]);
        Order::factory()->for($customer)->create(['order_number' => 4, 'status' => OrderStatus::Accepted]);

        WelcomeCustomer::dispatchSync($this->customerMessage('📦 Order status'));

        Http::assertSent(fn (Request $request): bool => str_contains($request['body_text'], 'order #4 confirm ho gaya')
            && $request['buttons'] === ['1' => '📦 Order status']);
    }

    public function test_the_order_status_button_answers_in_english_when_the_customer_prefers_english(): void
    {
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE, 'preferred_language' => 'en']);
        Order::factory()->for($customer)->create(['order_number' => 4, 'status' => OrderStatus::Accepted]);

        WelcomeCustomer::dispatchSync($this->customerMessage('📦 Order status'));

        Http::assertSent(fn (Request $request): bool => str_contains($request['body_text'], 'Your order #4 is confirmed')
            && $request['buttons'] === ['1' => '📦 Order status']);
    }

    public function test_customer_can_cancel_before_the_shop_accepts_and_the_shop_is_told(): void
    {
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => '918851613806']);
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE]);
        $order = Order::factory()->for($customer)->create(['order_number' => 6, 'customer_name' => 'Ramnik']);

        WelcomeCustomer::dispatchSync($this->customerMessage('❌ Order cancel #6'));

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'order.status_changed')->sole()->actor->is($customer));
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '918851613806'
            && str_contains($request['message_body'], 'Ramnik ne order #6 cancel kar diya'));
    }

    public function test_customer_cannot_cancel_once_the_shop_has_accepted(): void
    {
        $this->vendor->update(['contact_phone' => '+91 88516 13806']);
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE]);
        $order = Order::factory()->for($customer)->create(['order_number' => 6, 'status' => OrderStatus::Accepted]);

        WelcomeCustomer::dispatchSync($this->customerMessage('❌ Order cancel #6'));

        $this->assertSame(OrderStatus::Accepted, $order->fresh()->status);
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === self::CUSTOMER_PHONE
            && str_contains($request['message_body'], 'cancel nahi ho sakta')
            && str_contains($request['message_body'], '+91 88516 13806'));
    }

    public function test_tells_the_customer_when_the_shop_is_paused(): void
    {
        $this->addDish();
        $this->vendor->update(['is_accepting_orders' => false]);

        WelcomeCustomer::dispatchSync($this->customerMessage());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message')
            && str_contains($request['message_body'], 'abhi naye orders nahi le raha'));
    }

    public function test_a_message_about_an_open_order_goes_to_the_shop_tagged_with_the_order(): void
    {
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => '918851613806']);
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE]);
        $order = Order::factory()->for($customer)->create(['order_number' => 8, 'customer_name' => 'Ramnik', 'status' => OrderStatus::Accepted]);
        $event = $this->customerMessage('Bhaiya kitna time lagega?');

        WelcomeCustomer::dispatchSync($event);
        WelcomeCustomer::dispatchSync($this->customerMessage('Gate no. 2 par aana'));

        $this->assertSame($order->id, $event->fresh()->order_id);
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === '918851613806'
            && str_starts_with($request['message_body'], '💬 *Order #8 · Ramnik*')
            && str_contains($request['message_body'], 'Bhaiya kitna time lagega?'));
        $receipts = OutboundMessage::where('recipient_phone_number', self::CUSTOMER_PHONE)->get();
        $this->assertCount(1, $receipts);
        $this->assertStringContainsString('Neekita Cloud Kitchen* ko bhej diya', $receipts->sole()->body);
        $this->assertSame(3, OutboundMessage::where('order_id', $order->id)->count());
    }

    public function test_an_ok_about_an_open_order_needs_no_reply(): void
    {
        $this->addDish();
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE]);
        Order::factory()->for($customer)->create(['status' => OrderStatus::Ready]);

        WelcomeCustomer::dispatchSync($this->customerMessage('Ok thanks 👍'));

        Http::assertNothingSent();
    }

    public function test_a_message_after_the_order_is_finished_gets_the_order_link(): void
    {
        $this->addDish();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => '918851613806']);
        $customer = Customer::factory()->for($this->vendor)->create(['phone_number' => self::CUSTOMER_PHONE]);
        Order::factory()->for($customer)->create(['status' => OrderStatus::Completed]);

        WelcomeCustomer::dispatchSync($this->customerMessage('Kal ke liye order karna hai'));

        Http::assertSent(fn (Request $request): bool => ($request['interactive_type'] ?? null) === 'cta_url');
        Http::assertNotSent(fn (Request $request): bool => $request['phone_number'] === '918851613806');
    }

    public function test_tells_the_customer_when_the_menu_is_empty(): void
    {
        WelcomeCustomer::dispatchSync($this->customerMessage());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message')
            && str_contains($request['message_body'], 'menu abhi taiyaar ho raha hai'));
    }

    public function test_replies_in_english_when_the_customer_writes_in_english(): void
    {
        $this->addDish();

        WelcomeCustomer::dispatchSync($this->customerMessage('Hello, I want to order'));

        $this->assertSame('en', Customer::sole()->preferred_language);
        Http::assertSent(fn (Request $request): bool => ($request['interactive_type'] ?? null) === 'cta_url'
            && str_contains($request['body_text'], 'Welcome to')
            && str_contains($request['body_text'], 'Choose items and set the quantity')
            && ! str_contains($request['body_text'], 'aapka swagat'));
    }

    public function test_sends_a_boutique_customer_the_catalogue_order_button(): void
    {
        app(SyncBusinessTemplates::class)->handle();
        $this->vendor = Vendor::factory()->boutique()->create(['business_name' => 'Meera Boutique']);
        VendorChannel::factory()->for($this->vendor)->create();
        $this->addDish();

        WelcomeCustomer::dispatchSync($this->customerMessage($this->vendor->shop_code.' catalogue'));

        Http::assertSent(fn (Request $request): bool => ($request['cta_url']['display_text'] ?? null) === 'Catalogue & Order'
            && str_contains($request['body_text'], 'Meera Boutique'));
    }
}

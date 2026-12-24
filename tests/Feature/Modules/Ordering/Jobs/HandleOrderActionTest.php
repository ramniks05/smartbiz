<?php

namespace Tests\Feature\Modules\Ordering\Jobs;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\HandleOrderAction;
use App\Modules\Ordering\Jobs\NotifyOrderStatusChanged;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Enums\VendorMemberRole;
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
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class HandleOrderActionTest extends TestCase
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
        Http::fake(['portal.test/*' => fn () => Http::response(['result' => 'success', 'data' => ['wamid' => 'wamid.'.fake()->uuid(), 'status' => 'accepted']])]);
        Queue::fake([NotifyOrderStatusChanged::class]);

        $this->vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($this->vendor)->create();
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::OWNER_PHONE]);
        $this->order = Order::factory()->for(Customer::factory()->for($this->vendor))->create(['order_number' => 12]);
    }

    private function tap(string $text, string $phoneNumber = self::OWNER_PHONE): void
    {
        HandleOrderAction::dispatchSync(InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'sender_phone_number' => $phoneNumber,
            'body' => $text,
            'payload' => [],
            'vendor_id' => $this->vendor->id,
            'channel_type' => ChannelType::Central,
            'sender_role' => SenderRole::Member,
            'routing_outcome' => RoutingOutcome::Routed,
            'processed_at' => now(),
        ]));
    }

    public function test_accept_button_accepts_the_order_and_offers_the_next_steps(): void
    {
        $this->tap('✅ Accept #12');

        $this->assertSame(OrderStatus::Accepted, $this->order->fresh()->status);
        Queue::assertPushed(NotifyOrderStatusChanged::class);
        Http::assertSent(fn (Request $request): bool => $request['phone_number'] === self::OWNER_PHONE
            && str_contains($request['body_text'], 'Order #12 accept ho gaya')
            && $request['buttons'] === ['1' => '🍳 Ready #12', '2' => '✔️ Done #12', '3' => '🚫 Cancel #12']);
    }

    public function test_a_delivery_order_offers_sending_it_out(): void
    {
        $this->order->update(['status' => OrderStatus::Accepted, 'fulfilment' => Fulfilment::Delivery, 'delivery_address' => 'Sector 5']);

        $this->tap('🍳 Ready #12');

        Http::assertSent(fn (Request $request): bool => $request['buttons'] === ['1' => '🛵 Bhej diya #12', '2' => '✔️ Done #12', '3' => '🚫 Cancel #12']);
    }

    public function test_finishing_an_order_replies_without_buttons(): void
    {
        $this->order->update(['status' => OrderStatus::Ready]);

        $this->tap('✔️ Done #12');

        $this->assertSame(OrderStatus::Completed, $this->order->fresh()->status);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/contact/send-message')
            && str_contains($request['message_body'], 'Order #12 poora hua'));
    }

    public function test_tapping_an_old_button_again_explains_instead_of_changing(): void
    {
        $this->order->update(['status' => OrderStatus::Completed]);

        $this->tap('✅ Accept #12');

        $this->assertSame(OrderStatus::Completed, $this->order->fresh()->status);
        Queue::assertNothingPushed();
        Http::assertSent(fn (Request $request): bool => str_contains($request['message_body'], 'Order #12 abhi poora hai'));
    }

    public function test_reports_an_unknown_order(): void
    {
        $this->tap('accept #99');

        Http::assertSent(fn (Request $request): bool => str_contains($request['message_body'], 'Order #99 nahi mila'));
    }

    public function test_delivery_staff_cannot_change_orders(): void
    {
        app(TenantContext::class)->run($this->vendor, fn () => VendorMember::factory()->for($this->vendor)->create([
            'phone_number' => '919000000002', 'role' => VendorMemberRole::Delivery, 'verified_at' => now(),
        ]));

        $this->tap('✅ Accept #12', '919000000002');

        $this->assertSame(OrderStatus::Placed, $this->order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_reads_button_titles_and_typed_shortcuts(): void
    {
        $buttons = app(OrderButtons::class);

        $this->assertSame(['order_number' => 12, 'status' => OrderStatus::Accepted], $buttons->parseOwnerAction('✅ Accept #12'));
        $this->assertSame(['order_number' => 7, 'status' => OrderStatus::OutForDelivery], $buttons->parseOwnerAction('🛵 bhej diya #7'));
        $this->assertSame(['order_number' => 3, 'status' => OrderStatus::Rejected], $buttons->parseOwnerAction(' reject #3 '));
        $this->assertNull($buttons->parseOwnerAction('accept 12 jaldi'));
        $this->assertNull($buttons->parseOwnerAction('Aaj ki sale batao'));
    }
}

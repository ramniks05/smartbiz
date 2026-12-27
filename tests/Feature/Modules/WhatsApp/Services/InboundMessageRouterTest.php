<?php

namespace Tests\Feature\Modules\WhatsApp\Services;

use App\Modules\Ordering\Models\Customer;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Data\InboundRoute;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use App\Modules\WhatsApp\Services\CentralShopSession;
use App\Modules\WhatsApp\Services\InboundMessageRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboundMessageRouterTest extends TestCase
{
    use RefreshDatabase;

    private const CENTRAL_NUMBER_ID = '100000000000001';

    private const DEDICATED_NUMBER_ID = '200000000000002';

    private const SENDER = '917903152429';

    protected function setUp(): void
    {
        parent::setUp();

        config(['smartbiz.whatsapp.central_phone_number_id' => self::CENTRAL_NUMBER_ID]);
    }

    private function message(string $receivingNumberId, ?string $body = 'Hi'): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'receiving_phone_number_id' => $receivingNumberId,
            'sender_phone_number' => self::SENDER,
            'body' => $body,
            'payload' => [],
        ]);
    }

    private function centralVendor(): Vendor
    {
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->create();

        return $vendor;
    }

    private function route(InboundEvent $event): InboundRoute
    {
        return app(InboundMessageRouter::class)->route($event);
    }

    public function test_dedicated_number_routes_a_stranger_as_customer_of_that_vendor(): void
    {
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->dedicated(self::DEDICATED_NUMBER_ID)->create();

        $route = $this->route($this->message(self::DEDICATED_NUMBER_ID));

        $this->assertSame(RoutingOutcome::Routed, $route->outcome);
        $this->assertSame(ChannelType::Dedicated, $route->channel);
        $this->assertSame(SenderRole::Customer, $route->senderRole);
        $this->assertTrue($route->vendor->is($vendor));
    }

    public function test_dedicated_number_recognizes_the_vendors_own_member(): void
    {
        $vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($vendor)->dedicated(self::DEDICATED_NUMBER_ID)->create();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);

        $this->assertSame(SenderRole::Member, $this->route($this->message(self::DEDICATED_NUMBER_ID))->senderRole);
    }

    public function test_member_of_another_shop_using_a_shop_code_is_treated_as_customer(): void
    {
        $otherVendor = Vendor::factory()->create();
        VendorMember::factory()->for($otherVendor)->owner()->create(['phone_number' => self::SENDER]);
        $vendor = $this->centralVendor();

        $route = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Menu please '.$vendor->shop_code));

        $this->assertTrue($route->vendor->is($vendor));
        $this->assertSame(SenderRole::Customer, $route->senderRole);
    }

    public function test_central_number_leaves_a_member_without_a_shop_code_to_the_portal_bots(): void
    {
        $vendor = $this->centralVendor();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);

        $route = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Aaj kitne orders aaye?'));

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $route->outcome);
        $this->assertSame(SenderRole::Member, $route->senderRole);
        $this->assertNull($route->vendor);
    }

    public function test_a_shop_code_keeps_the_member_with_their_shop_while_they_keep_writing(): void
    {
        $vendor = $this->centralVendor();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);

        $this->route($this->message(self::CENTRAL_NUMBER_ID, $vendor->shop_code));
        $this->travel(CentralShopSession::MINUTES_OPEN - 1)->minutes();
        $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Menu dikhao'));
        $this->travel(CentralShopSession::MINUTES_OPEN - 1)->minutes();
        $route = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Aaj kitne orders aaye?'));

        $this->assertSame(RoutingOutcome::Routed, $route->outcome);
        $this->assertSame(SenderRole::Member, $route->senderRole);
        $this->assertTrue($route->vendor->is($vendor));
    }

    public function test_exit_hands_the_sender_back_to_the_portal_bots(): void
    {
        $vendor = $this->centralVendor();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);

        $this->route($this->message(self::CENTRAL_NUMBER_ID, $vendor->shop_code));
        $exit = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Exit'));
        $next = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Hi'));

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $exit->outcome);
        $this->assertSame(RoutingOutcome::NeedsShopSelection, $next->outcome);
    }

    public function test_the_shop_session_closes_after_a_quiet_spell(): void
    {
        $vendor = $this->centralVendor();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);

        $this->route($this->message(self::CENTRAL_NUMBER_ID, $vendor->shop_code));
        $this->travel(CentralShopSession::MINUTES_OPEN + 1)->minutes();

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Hi'))->outcome);
    }

    public function test_a_reply_to_a_shop_message_reaches_that_shop_without_a_code(): void
    {
        $vendor = $this->centralVendor();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);
        OutboundMessage::create([
            'vendor_id' => $vendor->id,
            'recipient_phone_number' => self::SENDER,
            'body' => 'New order #12',
            'whatsapp_message_id' => 'wamid.order-alert',
            'delivery_status' => 'sent',
        ]);
        $event = $this->message(self::CENTRAL_NUMBER_ID, '✅ Accept #12');
        $event->update(['replied_to_message_id' => 'wamid.order-alert']);

        $route = $this->route($event);

        $this->assertSame(RoutingOutcome::Routed, $route->outcome);
        $this->assertSame(SenderRole::Member, $route->senderRole);
        $this->assertTrue($route->vendor->is($vendor));
    }

    public function test_a_reply_to_a_message_the_shop_did_not_send_is_left_to_the_portal_bots(): void
    {
        $vendor = $this->centralVendor();
        VendorMember::factory()->for($vendor)->owner()->create(['phone_number' => self::SENDER]);
        $event = $this->message(self::CENTRAL_NUMBER_ID, 'Website Development');
        $event->update(['replied_to_message_id' => 'wamid.portal-bot-list']);

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $this->route($event)->outcome);
    }

    public function test_central_number_asks_a_multi_shop_member_to_choose_a_shop(): void
    {
        foreach ([$this->centralVendor(), $this->centralVendor()] as $vendor) {
            VendorMember::factory()->for($vendor)->create(['phone_number' => self::SENDER]);
        }

        $route = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Aaj ke orders'));

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $route->outcome);
        $this->assertSame(SenderRole::Member, $route->senderRole);
        $this->assertNull($route->vendor);
    }

    public function test_central_number_asks_an_unknown_customer_without_a_code_to_choose_a_shop(): void
    {
        $this->centralVendor();

        $route = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Hi'));

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $route->outcome);
        $this->assertSame(SenderRole::Customer, $route->senderRole);
    }

    public function test_a_recent_customer_without_a_code_is_left_to_the_portal_bots(): void
    {
        $vendor = $this->centralVendor();
        Customer::factory()->for($vendor)->create(['phone_number' => self::SENDER, 'last_message_at' => now()->subDays(2)]);

        $this->assertSame(RoutingOutcome::NeedsShopSelection, $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Hi'))->outcome);
    }

    public function test_a_customer_who_wrote_a_shop_code_keeps_talking_to_that_shop(): void
    {
        $vendor = $this->centralVendor();

        $this->route($this->message(self::CENTRAL_NUMBER_ID, $vendor->shop_code));
        $route = $this->route($this->message(self::CENTRAL_NUMBER_ID, 'Order kab aayega?'));

        $this->assertSame(RoutingOutcome::Routed, $route->outcome);
        $this->assertSame(SenderRole::Customer, $route->senderRole);
        $this->assertTrue($route->vendor->is($vendor));
    }

    public function test_message_to_an_unknown_number_is_not_routed(): void
    {
        $route = $this->route($this->message('999999999999999'));

        $this->assertSame(RoutingOutcome::UnknownReceivingNumber, $route->outcome);
        $this->assertNull($route->vendor);
    }

    public function test_status_update_is_not_routed_to_a_shop(): void
    {
        $event = InboundEvent::create([
            'event_type' => InboundEventType::Status,
            'whatsapp_message_id' => 'wamid.outgoing-1',
            'delivery_status' => 'delivered',
            'payload' => [],
        ]);

        $this->assertSame(RoutingOutcome::StatusUpdate, $this->route($event)->outcome);
    }
}

<?php

namespace Tests\Feature\Modules\WhatsApp\Jobs;

use App\Modules\Assistant\Jobs\AskForDishPhoto;
use App\Modules\Assistant\Jobs\AttachDishPhoto;
use App\Modules\Assistant\Jobs\HandleMenuPhotoDraft;
use App\Modules\Assistant\Jobs\HandleOwnerOption;
use App\Modules\Assistant\Jobs\ReadMenuPhoto;
use App\Modules\Assistant\Jobs\ReplyToMember;
use App\Modules\Assistant\Jobs\SendOwnerMenu;
use App\Modules\Assistant\Services\MenuPhotoDraft;
use App\Modules\Assistant\Services\OwnerMenu;
use App\Modules\Ordering\Jobs\ForwardReplyToCustomer;
use App\Modules\Ordering\Jobs\HandleOrderAction;
use App\Modules\Ordering\Jobs\WelcomeCustomer;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Jobs\ProcessInboundEvent;
use App\Modules\WhatsApp\Jobs\SwitchPortalAiBot;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use App\Modules\WhatsApp\Services\CentralShopSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProcessInboundEventTest extends TestCase
{
    use RefreshDatabase;

    private const CENTRAL_NUMBER_ID = '100000000000001';

    private const SENDER = '917903152429';

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        config(['smartbiz.whatsapp.central_phone_number_id' => self::CENTRAL_NUMBER_ID]);
        Queue::fake([ReplyToMember::class, WelcomeCustomer::class, SendOwnerMenu::class, HandleOrderAction::class, HandleOwnerOption::class, ReadMenuPhoto::class, HandleMenuPhotoDraft::class, AttachDishPhoto::class, AskForDishPhoto::class, ForwardReplyToCustomer::class, SwitchPortalAiBot::class]);

        $this->vendor = Vendor::factory()->create();
        VendorChannel::factory()->for($this->vendor)->create();
    }

    private function message(?string $body = 'Aaj ka menu dikhao'): InboundEvent
    {
        return InboundEvent::create([
            'event_type' => InboundEventType::Message,
            'whatsapp_message_id' => 'wamid.'.fake()->uuid(),
            'receiving_phone_number_id' => self::CENTRAL_NUMBER_ID,
            'sender_phone_number' => self::SENDER,
            'body' => $body,
            'payload' => [],
        ]);
    }

    private function memberWhoWroteTheShopCode(): void
    {
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::SENDER]);
        app(CentralShopSession::class)->open(self::SENDER, $this->vendor);
    }

    public function test_routes_a_member_message_and_queues_an_assistant_reply(): void
    {
        $this->memberWhoWroteTheShopCode();
        $event = $this->message();

        ProcessInboundEvent::dispatchSync($event);

        $event->refresh();
        $this->assertSame(RoutingOutcome::Routed, $event->routing_outcome);
        $this->assertSame(SenderRole::Member, $event->sender_role);
        $this->assertSame($this->vendor->id, $event->vendor_id);
        Queue::assertPushed(ReplyToMember::class, fn (ReplyToMember $job): bool => $job->event->is($event));
    }

    public function test_a_member_greeting_gets_the_options_list(): void
    {
        $this->memberWhoWroteTheShopCode();

        ProcessInboundEvent::dispatchSync($this->message('Hi'));

        Queue::assertPushed(SendOwnerMenu::class);
        Queue::assertNotPushed(ReplyToMember::class);
    }

    public function test_a_tapped_order_button_is_handled_without_the_assistant(): void
    {
        $this->memberWhoWroteTheShopCode();

        ProcessInboundEvent::dispatchSync($this->message('✅ Accept #12'));

        Queue::assertPushed(HandleOrderAction::class);
        Queue::assertNotPushed(ReplyToMember::class);
    }

    public function test_a_tapped_option_asks_the_assistant_for_that_request(): void
    {
        $this->memberWhoWroteTheShopCode();
        $event = $this->message('📊 Aaj ki sale');
        $event->update(['interactive_reply_id' => 'owner:sales_today']);

        ProcessInboundEvent::dispatchSync($event);

        Queue::assertPushed(ReplyToMember::class, fn (ReplyToMember $job): bool => $job->prompt === 'Aaj ki sales report do.');
    }

    public function test_menu_options_and_item_taps_are_handled_without_the_assistant(): void
    {
        $this->memberWhoWroteTheShopCode();
        $stockTap = $this->message('🍽️ Menu / Item khatam');
        $itemTap = $this->message('Veg Thali');
        $itemTap->update(['interactive_reply_id' => 'product:toggle:7']);

        ProcessInboundEvent::dispatchSync($stockTap);
        ProcessInboundEvent::dispatchSync($itemTap);

        Queue::assertPushed(HandleOwnerOption::class, fn (HandleOwnerOption $job): bool => $job->option === OwnerMenu::STOCK);
        Queue::assertPushed(HandleOwnerOption::class, fn (HandleOwnerOption $job): bool => $job->option === 'product:toggle:7');
        Queue::assertNotPushed(ReplyToMember::class);
    }

    public function test_a_member_menu_photo_and_its_buttons_are_handled_without_the_assistant(): void
    {
        $this->memberWhoWroteTheShopCode();
        $photo = $this->message('Yeh menu add karo');
        $photo->update(['media' => ['type' => 'image', 'link' => 'https://portal.test/media/menu.jpg', 'mime_type' => 'image/jpeg']]);

        ProcessInboundEvent::dispatchSync($photo);
        ProcessInboundEvent::dispatchSync($this->message(MenuPhotoDraft::CONFIRM));

        Queue::assertPushed(ReadMenuPhoto::class, fn (ReadMenuPhoto $job): bool => $job->event->is($photo));
        Queue::assertPushed(HandleMenuPhotoDraft::class, fn (HandleMenuPhotoDraft $job): bool => $job->button === MenuPhotoDraft::CONFIRM);
        Queue::assertNotPushed(ReplyToMember::class);
        Queue::assertNotPushed(AttachDishPhoto::class);
    }

    public function test_a_member_can_ask_to_set_a_dish_photo(): void
    {
        $this->memberWhoWroteTheShopCode();
        $event = $this->message('Paneer Tikka ki photo');

        ProcessInboundEvent::dispatchSync($event);

        Queue::assertPushed(AskForDishPhoto::class, fn (AskForDishPhoto $job): bool => $job->event->is($event));
        Queue::assertNotPushed(ReplyToMember::class);
        Queue::assertNotPushed(ReadMenuPhoto::class);
    }

    public function test_a_swipe_reply_is_tied_to_the_order_of_the_message_replied_to(): void
    {
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::SENDER]);
        $order = Order::factory()->for(Customer::factory()->for($this->vendor))->create(['order_number' => 8]);
        foreach (['wamid.note' => "💬 *Order #8 · Ramnik*\nKitna time?", 'wamid.alert' => '🛎️ Naya order #8'] as $messageId => $body) {
            OutboundMessage::create(['vendor_id' => $this->vendor->id, 'order_id' => $order->id, 'recipient_phone_number' => self::SENDER, 'body' => $body, 'whatsapp_message_id' => $messageId, 'delivery_status' => 'read']);
        }
        $replyToNote = $this->message('10 min');
        $replyToNote->update(['replied_to_message_id' => 'wamid.note']);
        $replyToAlert = $this->message('Paneer khatam hai, customer ko bolo');
        $replyToAlert->update(['replied_to_message_id' => 'wamid.alert']);

        ProcessInboundEvent::dispatchSync($replyToNote);
        ProcessInboundEvent::dispatchSync($replyToAlert);

        Queue::assertPushed(ForwardReplyToCustomer::class, fn (ForwardReplyToCustomer $job): bool => $job->event->is($replyToNote));
        Queue::assertPushed(ReplyToMember::class, fn (ReplyToMember $job): bool => $job->prompt === '[Reply to the message about order #8] Paneer khatam hai, customer ko bolo');
    }

    public function test_welcomes_a_customer_instead_of_queuing_an_assistant_reply(): void
    {
        $event = $this->message('Hi '.$this->vendor->shop_code);

        ProcessInboundEvent::dispatchSync($event);

        Queue::assertNotPushed(ReplyToMember::class);
        Queue::assertPushed(WelcomeCustomer::class, fn (WelcomeCustomer $job): bool => $job->event->is($event));
    }

    public function test_does_not_answer_a_stranger_who_names_no_shop(): void
    {
        ProcessInboundEvent::dispatchSync($this->message('Website banwani hai'));

        Queue::assertNothingPushed();
    }

    public function test_leaves_a_member_who_names_no_shop_to_the_portal_bots(): void
    {
        VendorMember::factory()->for($this->vendor)->owner()->create(['phone_number' => self::SENDER]);

        ProcessInboundEvent::dispatchSync($this->message('Our Services'));

        Queue::assertNothingPushed();
    }

    public function test_a_shop_code_pauses_the_portal_ai_bot_once_for_the_session(): void
    {
        ProcessInboundEvent::dispatchSync($this->message($this->vendor->shop_code));
        ProcessInboundEvent::dispatchSync($this->message('Menu dikhao'));

        Queue::assertPushedTimes(SwitchPortalAiBot::class, 1);
        Queue::assertPushed(SwitchPortalAiBot::class, fn (SwitchPortalAiBot $job): bool => $job->phoneNumber === self::SENDER && ! $job->enabled);
    }

    public function test_the_portal_ai_bot_resumes_with_a_greeting_once_the_session_has_ended(): void
    {
        ProcessInboundEvent::dispatchSync($this->message($this->vendor->shop_code));
        $this->travel(CentralShopSession::MINUTES_OPEN + 1)->minutes();
        ProcessInboundEvent::dispatchSync($this->message('Hi'));
        ProcessInboundEvent::dispatchSync($this->message('Website banwani hai'));

        Queue::assertPushedTimes(SwitchPortalAiBot::class, 2);
        Queue::assertPushed(SwitchPortalAiBot::class, fn (SwitchPortalAiBot $job): bool => $job->enabled && $job->greeting === SwitchPortalAiBot::WELCOME_BACK);
    }

    public function test_exit_resumes_the_portal_ai_bot_and_leaves_the_greeting_to_the_portal(): void
    {
        ProcessInboundEvent::dispatchSync($this->message($this->vendor->shop_code));
        ProcessInboundEvent::dispatchSync($this->message('EXIT'));

        Queue::assertPushed(SwitchPortalAiBot::class, fn (SwitchPortalAiBot $job): bool => $job->enabled && $job->greeting === null);
        Queue::assertPushedTimes(WelcomeCustomer::class, 1);
    }

    public function test_does_not_queue_an_assistant_reply_for_a_member_message_without_text(): void
    {
        $this->memberWhoWroteTheShopCode();

        ProcessInboundEvent::dispatchSync($this->message(null));

        Queue::assertNotPushed(ReplyToMember::class);
    }
}

<?php

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\Assistant\Jobs\AskForDishPhoto;
use App\Modules\Assistant\Jobs\AttachDishPhoto;
use App\Modules\Assistant\Jobs\HandleMenuPhotoDraft;
use App\Modules\Assistant\Jobs\HandleOwnerOption;
use App\Modules\Assistant\Jobs\ReadMenuPhoto;
use App\Modules\Assistant\Jobs\ReplyToMember;
use App\Modules\Assistant\Jobs\SendOwnerMenu;
use App\Modules\Assistant\Services\DishPhotoLookup;
use App\Modules\Assistant\Services\MenuPhotoDraft;
use App\Modules\Assistant\Services\OwnerMenu;
use App\Modules\Catalog\Services\DishPhotoRequest;
use App\Modules\Ordering\Jobs\ForwardReplyToCustomer;
use App\Modules\Ordering\Jobs\HandleOrderAction;
use App\Modules\Ordering\Jobs\WelcomeCustomer;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderConversation;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\WhatsApp\Data\InboundRoute;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\CentralShopSession;
use App\Modules\WhatsApp\Services\InboundMessageRouter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessInboundEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 30];

    public function __construct(public InboundEvent $event) {}

    public function handle(InboundMessageRouter $router, CentralShopSession $shopSession, OwnerMenu $ownerMenu, OrderButtons $orderButtons, MenuPhotoDraft $menuPhotoDraft, OrderConversation $orderConversation, DishPhotoRequest $dishPhotoRequest, DishPhotoLookup $dishPhotoLookup): void
    {
        if ($this->event->processed_at !== null) {
            return;
        }

        $route = $router->route($this->event);

        $this->event->update([
            'routing_outcome' => $route->outcome,
            'channel_type' => $route->channel,
            'sender_role' => $route->senderRole,
            'vendor_id' => $route->vendor?->id,
            'processed_at' => now(),
        ]);

        if ($route->outcome === RoutingOutcome::Routed && $route->senderRole === SenderRole::Member) {
            $this->answerMember($ownerMenu, $orderButtons, $menuPhotoDraft, $orderConversation, $dishPhotoRequest, $dishPhotoLookup);
        }

        if ($route->outcome === RoutingOutcome::Routed && $route->senderRole === SenderRole::Customer) {
            WelcomeCustomer::dispatch($this->event);
        }

        $this->switchPortalAiBot($route, $shopSession);
    }

    /**
     * On the central number the portal's AI bot pauses while a shop session is
     * open, and resumes once the sender is back with the central account.
     */
    private function switchPortalAiBot(InboundRoute $route, CentralShopSession $shopSession): void
    {
        $phoneNumber = $this->event->sender_phone_number;

        if ($route->channel !== ChannelType::Central || $phoneNumber === null) {
            return;
        }

        $isPaused = $shopSession->isPortalAiPaused($phoneNumber);

        if (! $isPaused && $route->outcome === RoutingOutcome::Routed && $shopSession->isOpen($phoneNumber)) {
            $shopSession->rememberPortalAiPaused($phoneNumber);
            SwitchPortalAiBot::dispatch($phoneNumber, false);
        } elseif ($isPaused && $route->outcome === RoutingOutcome::NeedsShopSelection) {
            $shopSession->forgetPortalAiPaused($phoneNumber);
            SwitchPortalAiBot::dispatch($phoneNumber, true, $shopSession->isExit($this->event->body) ? null : SwitchPortalAiBot::WELCOME_BACK);
        }
    }

    /**
     * Dish photos, menu photos, order buttons, the stock list, the shop link
     * and replies to a customer's message are handled directly; a reply to
     * another order message goes to the AI with that order named;
     * other options and free text go to the AI assistant.
     */
    private function answerMember(OwnerMenu $ownerMenu, OrderButtons $orderButtons, MenuPhotoDraft $menuPhotoDraft, OrderConversation $orderConversation, DishPhotoRequest $dishPhotoRequest, DishPhotoLookup $dishPhotoLookup): void
    {
        $event = $this->event;

        $replyId = (string) $event->interactive_reply_id;
        $isStockTap = str_starts_with($replyId, HandleOwnerOption::TOGGLE_PREFIX) || str_starts_with($replyId, HandleOwnerOption::SECTION_PREFIX);
        $option = $isStockTap ? $replyId : $ownerMenu->rowFor($event->interactive_reply_id, $event->body);

        if (AttachDishPhoto::shouldAttach($event, $dishPhotoRequest, $dishPhotoLookup)) {
            AttachDishPhoto::dispatch($event);
        } elseif (ReadMenuPhoto::canRead($event)) {
            ReadMenuPhoto::dispatch($event);
        } elseif ($dishPhotoRequest->asksForAnyPhoto($event->body) || $dishPhotoRequest->dishNameFromText($event->body) !== null) {
            AskForDishPhoto::dispatch($event);
        } elseif (($draftButton = $menuPhotoDraft->buttonFor($event->body)) !== null) {
            HandleMenuPhotoDraft::dispatch($event, $draftButton);
        } elseif ($event->body !== null && $orderButtons->parseOwnerAction($event->body) !== null) {
            HandleOrderAction::dispatch($event);
        } elseif ($isStockTap || in_array($option, [OwnerMenu::STOCK, OwnerMenu::SHARE, OwnerMenu::PENDING], true)) {
            HandleOwnerOption::dispatch($event, $option);
        } elseif ($event->body !== null && ($repliedMessage = $orderConversation->repliedMessage($event)) !== null) {
            $orderConversation->isCustomerNote($repliedMessage)
                ? ForwardReplyToCustomer::dispatch($event)
                : ReplyToMember::dispatch($event, "[Reply to the message about order #{$repliedMessage->order?->order_number}] {$event->body}");
        } elseif (($prompt = $ownerMenu->promptFor($event->interactive_reply_id, $event->body, $event->vendor)) !== null) {
            ReplyToMember::dispatch($event, $prompt);
        } elseif ($ownerMenu->isGreeting($event->body)) {
            SendOwnerMenu::dispatch($event);
        } elseif ($event->body !== null) {
            ReplyToMember::dispatch($event);
        }
    }
}

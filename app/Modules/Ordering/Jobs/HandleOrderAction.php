<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Actions\ChangeOrderStatus;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderConversation;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;

/**
 * Applies an order button a shop member tapped (or typed), e.g. "✅ Accept #12",
 * without going through the AI, and answers with the order's next buttons.
 * Without a number the order is the one swipe-replied to; failing that it is
 * applied only when a single order fits, otherwise the member is asked.
 */
class HandleOrderAction implements ShouldQueue
{
    use Queueable;

    private const MAX_CHOICES = 10;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, OrderButtons $buttons, ChangeOrderStatus $changeOrderStatus, OrderMessages $messages, VendorMessenger $messenger, OrderConversation $conversation): void
    {
        $event = $this->event;
        $action = $buttons->parseOwnerAction((string) $event->body);

        if ($event->vendor === null || $event->sender_phone_number === null || $action === null) {
            return;
        }

        $tenantContext->run($event->vendor, function () use ($event, $action, $buttons, $changeOrderStatus, $messages, $messenger, $conversation): void {
            $member = VendorMember::query()->handlesOrders()->where('phone_number', $event->sender_phone_number)->first();

            if ($member === null) {
                return;
            }

            $order = $action['order_number'] !== null
                ? Order::query()->where('order_number', $action['order_number'])->first()
                : $conversation->repliedOrder($event) ?? $this->onlyOrderFor($action['status'], $buttons, $messenger);

            if ($order === null) {
                if ($action['order_number'] !== null) {
                    $messenger->sendText($event->vendor, $event->sender_phone_number, "⚠️ Order #{$action['order_number']} nahi mila.", $event);
                }

                return;
            }

            $event->update(['order_id' => $order->id]);

            try {
                $changeOrderStatus->handle($order, $action['status'], $member);
            } catch (InvalidArgumentException) {
                $messenger->sendText($event->vendor, $event->sender_phone_number, "⚠️ Order #{$order->order_number} abhi {$order->status->label()} hai, isliye yeh nahi ho sakta.", $event, $order->id);

                return;
            }

            $reply = $messages->statusForOwner($order);
            $nextSteps = $buttons->forOwner($order, $reply);

            $nextSteps === null
                ? $messenger->sendText($event->vendor, $event->sender_phone_number, $reply, $event, $order->id)
                : $messenger->sendInteractive($event->vendor, $event->sender_phone_number, $nextSteps, $event, $order->id);
        });
    }

    /**
     * The single open order the action fits; with none or several, the
     * member is told or asked instead and null is returned.
     */
    private function onlyOrderFor(OrderStatus $status, OrderButtons $buttons, VendorMessenger $messenger): ?Order
    {
        $orders = Order::query()
            ->whereIn('status', array_values(array_filter(OrderStatus::open(), fn (OrderStatus $current): bool => $current->canMoveTo($status))))
            ->when($status === OrderStatus::OutForDelivery, fn ($query) => $query->where('fulfilment', Fulfilment::Delivery))
            ->oldest('placed_at')
            ->limit(self::MAX_CHOICES)
            ->get();

        if ($orders->count() === 1) {
            return $orders->first();
        }

        $event = $this->event;

        if ($orders->isEmpty()) {
            $messenger->sendText($event->vendor, $event->sender_phone_number, "Abhi aisa koi order nahi hai jis par yeh ho sake.\nChalu orders dekhne ke liye *hi* bhejiye aur Options se chuniye.", $event);

            return null;
        }

        $question = $buttons->whichOrder($orders->all(), $status);

        is_string($question)
            ? $messenger->sendText($event->vendor, $event->sender_phone_number, $question, $event)
            : $messenger->sendInteractive($event->vendor, $event->sender_phone_number, $question, $event);

        return null;
    }
}

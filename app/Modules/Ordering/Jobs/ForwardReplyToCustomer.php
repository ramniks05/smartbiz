<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Actions\MessageCustomer;
use App\Modules\Ordering\Services\OrderConversation;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends a member's swipe-reply to a customer's message on to that customer,
 * and confirms to the member which order and customer it went to.
 */
class ForwardReplyToCustomer implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, OrderConversation $conversation, MessageCustomer $messageCustomer, VendorMessenger $messenger): void
    {
        $event = $this->event;

        if ($event->vendor === null || $event->sender_phone_number === null || blank($event->body)) {
            return;
        }

        $tenantContext->run($event->vendor, function () use ($event, $conversation, $messageCustomer, $messenger): void {
            $member = VendorMember::query()->handlesOrders()->where('phone_number', $event->sender_phone_number)->first();
            $order = $conversation->repliedOrder($event);

            if ($member === null || $order === null) {
                return;
            }

            $event->update(['order_id' => $order->id]);

            $reply = $messageCustomer->handle($order, (string) $event->body, $member)
                ? "✅ {$order->customer_name} ko bhej diya (Order #{$order->order_number})."
                : "⚠️ Message {$order->customer_name} tak nahi gaya. Call kar lijiye: +{$order->customer_phone_number}";

            $messenger->sendText($event->vendor, $event->sender_phone_number, $reply, $event, $order->id);
        });
    }
}

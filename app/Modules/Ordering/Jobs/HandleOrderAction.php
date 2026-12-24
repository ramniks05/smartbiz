<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Actions\ChangeOrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;

/**
 * Applies an order button a shop member tapped (or typed), e.g. "✅ Accept #12",
 * without going through the AI, and answers with the order's next buttons.
 */
class HandleOrderAction implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, OrderButtons $buttons, ChangeOrderStatus $changeOrderStatus, OrderMessages $messages, VendorMessenger $messenger): void
    {
        $event = $this->event;
        $action = $buttons->parseOwnerAction((string) $event->body);

        if ($event->vendor === null || $event->sender_phone_number === null || $action === null) {
            return;
        }

        $tenantContext->run($event->vendor, function () use ($event, $action, $buttons, $changeOrderStatus, $messages, $messenger): void {
            $member = VendorMember::query()
                ->where('phone_number', $event->sender_phone_number)
                ->where('is_active', true)
                ->whereNotNull('verified_at')
                ->whereIn('role', [VendorMemberRole::Owner, VendorMemberRole::Staff])
                ->first();

            if ($member === null) {
                return;
            }

            $order = Order::query()->where('order_number', $action['order_number'])->first();

            if ($order === null) {
                $messenger->sendText($event->vendor, $event->sender_phone_number, "⚠️ Order #{$action['order_number']} nahi mila.", $event);

                return;
            }

            try {
                $changeOrderStatus->handle($order, $action['status'], $member);
            } catch (InvalidArgumentException) {
                $messenger->sendText($event->vendor, $event->sender_phone_number, "⚠️ Order #{$order->order_number} abhi {$order->status->label()} hai, isliye yeh nahi ho sakta.", $event);

                return;
            }

            $reply = $messages->statusForOwner($order);
            $nextSteps = $buttons->forOwner($order, $reply);

            $nextSteps === null
                ? $messenger->sendText($event->vendor, $event->sender_phone_number, $reply, $event)
                : $messenger->sendInteractive($event->vendor, $event->sender_phone_number, $nextSteps, $event);
        });
    }
}

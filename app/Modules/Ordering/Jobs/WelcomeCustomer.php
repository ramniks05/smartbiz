<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Actions\ChangeOrderStatus;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\CustomerLanguage;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderConversation;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Answers a customer's message: cancels an order they tap "Order cancel" on,
 * gives the status of their latest order when they ask for it, passes any
 * other message about an open order on to the shop, otherwise sends the
 * shop's order link. A customer who keeps typing
 * gets the link at most once every few minutes, unless they tap "Naya order".
 */
class WelcomeCustomer implements ShouldQueue
{
    use Queueable;

    public const LINK_COOLDOWN_MINUTES = 3;

    private const NOTE_RECEIPT_MINUTES = 10;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, StorefrontLink $storefrontLink, OrderButtons $buttons, OrderMessages $messages, ChangeOrderStatus $changeOrderStatus, OrderConversation $conversation, ShopCopy $shopCopy, CustomerLanguage $language): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $storefrontLink, $buttons, $messages, $changeOrderStatus, $conversation, $shopCopy, $language): void {
            $customer = Customer::query()->firstOrNew(['phone_number' => $event->sender_phone_number]);
            $customer->name ??= $event->sender_name;
            $customer->last_message_at = now();
            $replyLanguage = $conversation->isAcknowledgement($event->body)
                ? $language->of($customer)
                : $language->remember($customer, $event->body);

            $cancelOrderNumber = $buttons->parseCustomerCancel($event->body);

            if ($cancelOrderNumber !== null && $customer->exists) {
                $customer->save();
                $this->cancelOrder($customer, $cancelOrderNumber, $changeOrderStatus, $messages, $messenger, $replyLanguage);

                return;
            }

            $latestOrder = $customer->exists ? Order::query()->where('customer_id', $customer->id)->latest('placed_at')->first() : null;
            $asksForStatus = $buttons->isCustomerButton($event->body, OrderButtons::CUSTOMER_ORDER_STATUS) || strcasecmp(trim((string) $event->body), 'status') === 0;

            if ($asksForStatus && $latestOrder !== null) {
                $customer->save();
                $messenger->sendInteractive($vendor, $customer->phone_number, $buttons->forCustomer($latestOrder, $messages->statusForCustomer($latestOrder, $vendor, language: $replyLanguage), $replyLanguage), $event, $latestOrder->id);

                return;
            }

            $wantsNewOrder = $buttons->isCustomerNewOrder($event->body);
            $hasOpenOrder = $latestOrder !== null && in_array($latestOrder->status, OrderStatus::open(), true);

            if (! $wantsNewOrder && $hasOpenOrder && $conversation->isNoteForShop($event->body, $vendor->shop_code)) {
                $customer->save();
                $this->forwardNote($latestOrder, $messages, $messenger, $replyLanguage);

                return;
            }

            if (! $wantsNewOrder && $hasOpenOrder && $conversation->isAcknowledgement($event->body)) {
                $customer->save();

                return;
            }

            if (! $wantsNewOrder && $customer->order_link_sent_at?->gt(now()->subMinutes(self::LINK_COOLDOWN_MINUTES))) {
                $customer->save();

                return;
            }

            $customer->order_link_sent_at = now();
            $customer->save();

            $isEnglish = $replyLanguage === CustomerLanguage::English;
            $greeting = $isEnglish
                ? (filled($customer->name) ? 'Hello '.Str::limit($customer->name, 30).' 👋' : 'Hello 👋')
                : (filled($customer->name) ? 'Namaste '.Str::limit($customer->name, 30).' 👋' : 'Namaste 👋');

            if (! $vendor->is_accepting_orders) {
                $paused = $isEnglish
                    ? "{$greeting}\n*{$vendor->business_name}* is not taking new orders right now. Please message again later."
                    : "{$greeting}\n*{$vendor->business_name}* abhi naye orders nahi le raha hai. Thodi der baad dobara message karein.";
                $messenger->sendText($vendor, $customer->phone_number, $paused, $event);

                return;
            }

            $copy = $shopCopy->forVendor($vendor);

            if (! Product::query()->where('status', ProductStatus::Active)->exists()) {
                $empty = $isEnglish
                    ? "{$greeting}\n*{$vendor->business_name}*'s {$copy['catalog_lower']} is being prepared. You will be able to order soon!"
                    : "{$greeting}\n*{$vendor->business_name}* ka {$copy['catalog_lower']} abhi taiyaar ho raha hai. Jaldi hi order kar payenge!";
                $messenger->sendText($vendor, $customer->phone_number, $empty, $event);

                return;
            }

            $body = $isEnglish
                ? "{$greeting}\nWelcome to *{$vendor->business_name}*!\n\n🛒 Tap *{$copy['order_button']}* below\n✓ Choose items and set the quantity\n📦 Place your order — status updates will come here on WhatsApp\n\n💵 Payment: Cash on Delivery"
                : "{$greeting}\n*{$vendor->business_name}* mein aapka swagat hai!\n\n🛒 Neeche *{$copy['order_button']}* dabaiye\n✓ Items chuniye, quantity set kijiye\n📦 Order kijiye — status yahin WhatsApp par milega\n\n💵 Payment: Cash on Delivery";

            $messenger->sendInteractive($vendor, $customer->phone_number, InteractiveMessage::link(
                body: $body,
                displayText: $copy['order_button'],
                url: $storefrontLink->menu($customer),
                headerText: $copy['emoji'].' '.mb_substr($vendor->business_name, 0, 55),
                footer: "Shop code {$vendor->shop_code}",
            ), $event);
        });
    }

    /**
     * Passes the customer's message to the shop's order handlers, tagged with
     * the order, and tells the customer once in a while that it went through.
     */
    private function forwardNote(Order $order, OrderMessages $messages, VendorMessenger $messenger, string $replyLanguage): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        $event->update(['order_id' => $order->id]);

        foreach (VendorMember::query()->handlesOrders()->pluck('phone_number')->unique() as $phoneNumber) {
            $messenger->sendText($vendor, $phoneNumber, $messages->customerNoteForOwner($order, (string) $event->body), orderId: $order->id);
        }

        $recentlyTold = OutboundMessage::query()
            ->where('order_id', $order->id)
            ->where('recipient_phone_number', $event->sender_phone_number)
            ->where(function ($query): void {
                $query->where('body', 'like', OrderConversation::NOTE_FORWARDED_PREFIX.'%')
                    ->orWhere('body', 'like', OrderConversation::NOTE_FORWARDED_PREFIX_EN.'%');
            })
            ->where('created_at', '>=', now()->subMinutes(self::NOTE_RECEIPT_MINUTES))
            ->exists();

        if (! $recentlyTold) {
            $messenger->sendText($vendor, $event->sender_phone_number, $messages->noteForwardedForCustomer($vendor, $replyLanguage), $event, $order->id);
        }
    }

    /**
     * A customer may cancel only until the shop accepts; the shop's order
     * handlers are told so nobody cooks it.
     */
    private function cancelOrder(Customer $customer, int $orderNumber, ChangeOrderStatus $changeOrderStatus, OrderMessages $messages, VendorMessenger $messenger, string $replyLanguage): void
    {
        $vendor = $this->event->vendor;
        $order = Order::query()->where('customer_id', $customer->id)->where('order_number', $orderNumber)->first();

        if ($order === null) {
            return;
        }

        if ($order->status !== OrderStatus::Placed) {
            $messenger->sendText($vendor, $customer->phone_number, $messages->cannotCancelForCustomer($order, $vendor, $replyLanguage), $this->event, $order->id);

            return;
        }

        $changeOrderStatus->handle($order, OrderStatus::Cancelled, $customer);

        foreach (VendorMember::query()->handlesOrders()->pluck('phone_number')->unique() as $phoneNumber) {
            $messenger->sendText($vendor, $phoneNumber, $messages->cancelledByCustomerForOwner($order), orderId: $order->id);
        }
    }
}

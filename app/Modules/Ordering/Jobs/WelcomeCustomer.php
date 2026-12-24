<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Actions\ChangeOrderStatus;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Answers a customer's message: cancels an order they tap "Order cancel" on,
 * gives the status of their latest order when they ask for it, otherwise
 * sends the shop's order link. A customer who keeps typing
 * gets the link at most once every few minutes, unless they tap "Naya order".
 */
class WelcomeCustomer implements ShouldQueue
{
    use Queueable;

    public const LINK_COOLDOWN_MINUTES = 3;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, StorefrontLink $storefrontLink, OrderButtons $buttons, OrderMessages $messages, ChangeOrderStatus $changeOrderStatus): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $storefrontLink, $buttons, $messages, $changeOrderStatus): void {
            $customer = Customer::query()->firstOrNew(['phone_number' => $event->sender_phone_number]);
            $customer->name ??= $event->sender_name;
            $customer->last_message_at = now();

            $cancelOrderNumber = $buttons->parseCustomerCancel($event->body);

            if ($cancelOrderNumber !== null && $customer->exists) {
                $customer->save();
                $this->cancelOrder($customer, $cancelOrderNumber, $changeOrderStatus, $messages, $messenger);

                return;
            }

            $latestOrder = $customer->exists ? Order::query()->where('customer_id', $customer->id)->latest('placed_at')->first() : null;
            $asksForStatus = $buttons->isCustomerButton($event->body, OrderButtons::CUSTOMER_ORDER_STATUS) || strcasecmp(trim((string) $event->body), 'status') === 0;

            if ($asksForStatus && $latestOrder !== null) {
                $customer->save();
                $messenger->sendInteractive($vendor, $customer->phone_number, $buttons->forCustomer($latestOrder, $messages->statusForCustomer($latestOrder, $vendor)), $event);

                return;
            }

            $wantsNewOrder = $buttons->isCustomerButton($event->body, OrderButtons::CUSTOMER_NEW_ORDER);

            if (! $wantsNewOrder && $customer->order_link_sent_at?->gt(now()->subMinutes(self::LINK_COOLDOWN_MINUTES))) {
                $customer->save();

                return;
            }

            $customer->order_link_sent_at = now();
            $customer->save();

            $greeting = filled($customer->name) ? 'Namaste '.Str::limit($customer->name, 30).' 👋' : 'Namaste 👋';

            if (! $vendor->is_accepting_orders) {
                $messenger->sendText($vendor, $customer->phone_number, "{$greeting}\n*{$vendor->business_name}* abhi naye orders nahi le raha hai. Thodi der baad dobara message karein.", $event);

                return;
            }

            if (! Product::query()->where('status', ProductStatus::Active)->exists()) {
                $messenger->sendText($vendor, $customer->phone_number, "{$greeting}\n*{$vendor->business_name}* ka menu abhi taiyaar ho raha hai. Jaldi hi order kar payenge!", $event);

                return;
            }

            $messenger->sendInteractive($vendor, $customer->phone_number, InteractiveMessage::link(
                body: "{$greeting}\n*{$vendor->business_name}* mein aapka swagat hai!\n\n🛒 Neeche *Menu & Order* dabaiye\n✓ Items chuniye, quantity set kijiye\n📦 Order kijiye — status yahin WhatsApp par milega\n\n💵 Payment: Cash on Delivery",
                displayText: 'Menu & Order',
                url: $storefrontLink->menu($customer),
                headerText: '🍽️ '.mb_substr($vendor->business_name, 0, 55),
                footer: "Shop code {$vendor->shop_code}",
            ), $event);
        });
    }

    /**
     * A customer may cancel only until the shop accepts; the shop's order
     * handlers are told so nobody cooks it.
     */
    private function cancelOrder(Customer $customer, int $orderNumber, ChangeOrderStatus $changeOrderStatus, OrderMessages $messages, VendorMessenger $messenger): void
    {
        $vendor = $this->event->vendor;
        $order = Order::query()->where('customer_id', $customer->id)->where('order_number', $orderNumber)->first();

        if ($order === null) {
            return;
        }

        if ($order->status !== OrderStatus::Placed) {
            $messenger->sendText($vendor, $customer->phone_number, $messages->cannotCancelForCustomer($order, $vendor), $this->event);

            return;
        }

        $changeOrderStatus->handle($order, OrderStatus::Cancelled, $customer);

        foreach (VendorMember::query()->handlesOrders()->pluck('phone_number')->unique() as $phoneNumber) {
            $messenger->sendText($vendor, $phoneNumber, $messages->cancelledByCustomerForOwner($order));
        }
    }
}

<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Tenancy\TenantContext;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Answers a customer's message with the shop's order link. A customer who
 * keeps typing gets the link at most once every few minutes.
 */
class WelcomeCustomer implements ShouldQueue
{
    use Queueable;

    public const LINK_COOLDOWN_MINUTES = 3;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, StorefrontLink $storefrontLink): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $storefrontLink): void {
            $customer = Customer::query()->firstOrNew(['phone_number' => $event->sender_phone_number]);
            $customer->name ??= $event->sender_name;
            $customer->last_message_at = now();

            if ($customer->order_link_sent_at?->gt(now()->subMinutes(self::LINK_COOLDOWN_MINUTES))) {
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
                body: "{$greeting}\n*{$vendor->business_name}* mein aapka swagat hai!\n\nNeeche button dabakar menu dekhiye, items ✓ select kijiye aur order kijiye.\nPayment: Cash on Delivery",
                displayText: 'Menu & Order',
                url: $storefrontLink->menu($customer),
                footer: "Shop code {$vendor->shop_code}",
            ), $event);
        });
    }
}

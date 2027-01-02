<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Services\DishPhotoLookup;
use App\Modules\Catalog\Services\DishPhotoRequest;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Remembers which dish a member wants a photo for, then asks them to send it.
 */
class AskForDishPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, DishPhotoRequest $requests, DishPhotoLookup $lookup, ShopCopy $shopCopy): void
    {
        $event = $this->event;
        $vendor = $event->vendor;
        $phoneNumber = $event->sender_phone_number;

        if ($vendor === null || $phoneNumber === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $phoneNumber, $messenger, $requests, $lookup, $shopCopy): void {
            if (! VendorMember::query()->handlesOrders()->where('phone_number', $phoneNumber)->exists()) {
                return;
            }

            $copy = $shopCopy->forVendor($vendor);
            $unit = $copy['is_kitchen'] ? 'dish' : 'product';

            if ($requests->asksForAnyPhoto($event->body)) {
                $messenger->sendText($vendor, $phoneNumber, "Kis {$unit} ki photo lagani hai?\nNaam likhiye, jaise *{$copy['photo_example']}*, phir us {$unit} ki photo bhejiye.", $event);

                return;
            }

            $dishName = $requests->dishNameFromText($event->body);

            if ($dishName === null) {
                return;
            }

            $matches = $lookup->matches($vendor, $dishName);

            if ($matches->isEmpty()) {
                $messenger->sendText($vendor, $phoneNumber, "{$copy['manage']} mein *{$dishName}* nahi mila. ".ucfirst($unit)." ka sahi naam likhiye, jaise *{$copy['photo_example']}*.", $event);

                return;
            }

            if ($matches->count() > 1) {
                $names = $matches->pluck('name')->implode(', ');
                $messenger->sendText($vendor, $phoneNumber, 'Kaunsi '.($copy['is_kitchen'] ? 'dish' : 'product')."? {$names}\nPoora naam likhiye, phir photo bhejiye.", $event);

                return;
            }

            $product = $matches->first();
            $requests->remember($vendor->id, $phoneNumber, $product->id);

            $action = filled($product->image_path) ? 'nayi photo' : 'photo';
            $messenger->sendText($vendor, $phoneNumber, "👍 *{$product->name}* ki {$action} bhejiye. Purani photo ho to woh replace ho jayegi.", $event);
        });
    }
}

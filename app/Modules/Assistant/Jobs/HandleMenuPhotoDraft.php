<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Services\MenuPhotoDraft;
use App\Modules\Catalog\Actions\ImportMenu;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;

/**
 * Adds the menu read from photos when the member taps "Menu add karo", or
 * drops it on "Rehne do".
 */
class HandleMenuPhotoDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public InboundEvent $event, public string $button) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, MenuPhotoDraft $drafts, ImportMenu $importMenu, ShopCopy $shopCopy): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $drafts, $importMenu, $shopCopy): void {
            $member = VendorMember::query()->handlesOrders()->where('phone_number', $event->sender_phone_number)->first();

            if ($member === null) {
                return;
            }

            $copy = $shopCopy->forVendor($vendor);
            $draft = $drafts->get($vendor->id, $event->sender_phone_number);

            if ($draft === null) {
                $messenger->sendText($vendor, $event->sender_phone_number, "Koi {$copy['manage_lower']} photo pending nahi hai.\n{$copy['manage']} ki photo bhejiye, main items padh kar dikha dunga.", $event);

                return;
            }

            if ($this->button === MenuPhotoDraft::DISCARD) {
                $drafts->forget($vendor->id, $event->sender_phone_number);
                $messenger->sendText($vendor, $event->sender_phone_number, "👍 Theek hai, photo wala {$copy['manage_lower']} add nahi kiya. Nayi photo kabhi bhi bhej sakte hain.", $event);

                return;
            }

            try {
                $result = $importMenu->handle($vendor, $draft, $member);
            } catch (ValidationException $exception) {
                $messenger->sendText($vendor, $event->sender_phone_number, "⚠️ {$copy['manage']} add nahi hua: {$exception->validator->errors()->first()}\nSaaf photo dobara bhejiye, ya woh item likh kar add kijiye.", $event);

                return;
            }

            $drafts->forget($vendor->id, $event->sender_phone_number);

            $messenger->sendText($vendor, $event->sender_phone_number, implode("\n", array_filter([
                "✅ *{$copy['manage']} add ho gaya!*",
                count($result['created']) > 0 ? '• '.count($result['created']).' naye items add hue' : null,
                count($result['sectioned']) > 0 ? '• '.count($result['sectioned']).' purane items unke section mein gaye' : null,
                count($result['unchanged']) > 0 ? '• '.count($result['unchanged'])." items pehle se {$copy['manage_lower']} par the (price nahi badla)" : null,
                '',
                'Customers ko order page par sab section-wise dikhega.',
                "Price badalna ho to likhiye, jaise: *{$copy['price_example']}*. Item khatam karne ke liye *hi* bhejiye aur {$copy['emoji']} {$copy['manage']} chuniye.",
            ], fn (?string $line): bool => $line !== null)), $event);
        });
    }
}

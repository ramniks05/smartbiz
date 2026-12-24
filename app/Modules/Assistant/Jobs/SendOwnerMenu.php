<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Services\OwnerMenu;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Answers a shop member's greeting with the options list.
 */
class SendOwnerMenu implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public function handle(TenantContext $tenantContext, OwnerMenu $ownerMenu, VendorMessenger $messenger): void
    {
        $event = $this->event;

        if ($event->vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($event->vendor, function () use ($event, $ownerMenu, $messenger): void {
            $member = VendorMember::query()
                ->where('phone_number', $event->sender_phone_number)
                ->where('is_active', true)
                ->whereNotNull('verified_at')
                ->first();

            if ($member !== null) {
                $messenger->sendInteractive($event->vendor, $event->sender_phone_number, $ownerMenu->message($event->vendor, $member), $event);
            }
        });
    }
}

<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Confirms a new order to the customer and alerts the shop's owners and
 * staff on WhatsApp with Accept / Reject buttons. Runs once only: a retry
 * could send the alerts twice.
 */
class NotifyOrderPlaced implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Order $order) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, OrderMessages $messages, OrderButtons $buttons): void
    {
        $order = $this->order->loadMissing(['items', 'vendor']);
        $vendor = $order->vendor;

        $tenantContext->run($vendor, function () use ($order, $vendor, $messenger, $messages, $buttons): void {
            $messenger->sendInteractive($vendor, $order->customer_phone_number, $buttons->forCustomer($order, $messages->placedForCustomer($order, $vendor)));

            $staffPhoneNumbers = VendorMember::query()
                ->where('is_active', true)
                ->whereNotNull('verified_at')
                ->whereIn('role', [VendorMemberRole::Owner, VendorMemberRole::Staff])
                ->pluck('phone_number')
                ->unique();

            $alertText = $messages->placedForOwner($order);
            $alert = $buttons->forOwner($order, $alertText);

            foreach ($staffPhoneNumbers as $phoneNumber) {
                $alert === null
                    ? $messenger->sendText($vendor, $phoneNumber, $alertText)
                    : $messenger->sendInteractive($vendor, $phoneNumber, $alert);
            }
        });
    }
}

<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Confirms a new order to the customer and alerts the shop's owners and
 * staff on WhatsApp. Runs once only: a retry could send the alerts twice.
 */
class NotifyOrderPlaced implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Order $order) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, OrderMessages $messages): void
    {
        $order = $this->order->loadMissing(['items', 'vendor']);
        $vendor = $order->vendor;

        $tenantContext->run($vendor, function () use ($order, $vendor, $messenger, $messages): void {
            $messenger->sendText($vendor, $order->customer_phone_number, $messages->placedForCustomer($order, $vendor));

            $staffPhoneNumbers = VendorMember::query()
                ->where('is_active', true)
                ->whereNotNull('verified_at')
                ->whereIn('role', [VendorMemberRole::Owner, VendorMemberRole::Staff])
                ->pluck('phone_number')
                ->unique();

            foreach ($staffPhoneNumbers as $phoneNumber) {
                $messenger->sendText($vendor, $phoneNumber, $messages->placedForOwner($order));
            }
        });
    }
}

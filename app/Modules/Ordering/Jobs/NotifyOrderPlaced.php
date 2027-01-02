<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\CustomerLanguage;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Shared\Support\Money;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Data\TemplateMessage;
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

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, OrderMessages $messages, OrderButtons $buttons, CustomerLanguage $language): void
    {
        $order = $this->order->loadMissing(['items', 'vendor', 'customer']);
        $vendor = $order->vendor;

        $tenantContext->run($vendor, function () use ($order, $vendor, $messenger, $messages, $buttons, $language): void {
            $replyLanguage = $language->of($order->customer);
            $messenger->sendInteractive($vendor, $order->customer_phone_number, $buttons->forCustomer($order, $messages->placedForCustomer($order, $vendor, $replyLanguage), $replyLanguage), orderId: $order->id);

            $staffPhoneNumbers = VendorMember::query()->handlesOrders()->pluck('phone_number')->unique();

            $alertText = $messages->placedForOwner($order);
            $alert = $buttons->forOwner($order, $alertText);
            $template = $this->alertTemplate($order);

            foreach ($staffPhoneNumbers as $phoneNumber) {
                $alert === null
                    ? $messenger->sendText($vendor, $phoneNumber, $alertText, orderId: $order->id)
                    : $messenger->sendInteractiveOrTemplate($vendor, $phoneNumber, $alert, $template, $order->id);
            }
        });
    }

    /**
     * Reaches staff who have not written in 24 hours; its "Orders dikhao"
     * button brings up the pending orders with their buttons.
     */
    private function alertTemplate(Order $order): ?TemplateMessage
    {
        $name = config('smartbiz.whatsapp.new_order_template');

        return filled($name) ? new TemplateMessage(
            name: (string) $name,
            language: (string) config('smartbiz.whatsapp.new_order_template_language'),
            bodyFields: [$order->vendor->business_name, (string) $order->order_number, $order->customer_name, Money::format($order->total_paise)],
        ) : null;
    }
}

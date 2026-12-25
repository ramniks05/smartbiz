<?php

namespace App\Modules\Ordering\Actions;

use App\Modules\Audit\AuditLogger;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Services\VendorMessenger;

/**
 * Sends a shop member's message to the customer of an order, from the shop's
 * WhatsApp number, so the member's own number stays private.
 */
class MessageCustomer
{
    public function __construct(
        private VendorMessenger $messenger,
        private OrderMessages $messages,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @return bool Whether WhatsApp accepted the message.
     */
    public function handle(Order $order, string $message, VendorMember $member): bool
    {
        $vendor = $order->vendor;

        $sent = $this->messenger->sendText(
            $vendor,
            $order->customer_phone_number,
            $this->messages->shopMessageForCustomer($order, $vendor, $message),
            orderId: $order->id,
        );

        $delivered = $sent !== null && $sent->delivery_status !== 'failed';

        $this->auditLogger->record('order.customer_messaged', $order, ['delivered' => $delivered], $member, $order->vendor_id);

        return $delivered;
    }
}

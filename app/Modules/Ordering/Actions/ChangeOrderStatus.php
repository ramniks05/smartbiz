<?php

namespace App\Modules\Ordering\Actions;

use App\Modules\Audit\AuditLogger;
use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Jobs\NotifyOrderStatusChanged;
use App\Modules\Ordering\Models\Customer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Models\VendorMember;
use InvalidArgumentException;

/**
 * Moves an order through its lifecycle and tells the customer about it.
 */
class ChangeOrderStatus
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @throws InvalidArgumentException When the order cannot move to that status.
     */
    public function handle(Order $order, OrderStatus $status, VendorMember|Customer $actor, ?string $reason = null): Order
    {
        if (! $order->status->canMoveTo($status)) {
            throw new InvalidArgumentException("Order #{$order->order_number} is {$order->status->value} and cannot become {$status->value}.");
        }

        if ($status === OrderStatus::OutForDelivery && $order->fulfilment !== Fulfilment::Delivery) {
            throw new InvalidArgumentException("Order #{$order->order_number} is a pickup order and cannot go out for delivery.");
        }

        $previousStatus = $order->status;
        $order->update(['status' => $status, 'status_changed_at' => now()]);

        $this->auditLogger->record('order.status_changed', $order, [
            'from' => $previousStatus->value,
            'to' => $status->value,
            'reason' => $reason,
            'via' => $actor instanceof Customer ? 'customer_whatsapp' : 'whatsapp_assistant',
        ], $actor, $order->vendor_id);

        NotifyOrderStatusChanged::dispatch($order, $reason);

        return $order;
    }
}

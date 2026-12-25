<?php

namespace App\Modules\Ordering\Jobs;

use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Tells the customer their order moved on (accepted, ready, ...). Runs once
 * only: a retry could send the update twice.
 */
class NotifyOrderStatusChanged implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Order $order, public ?string $reason = null) {}

    public function handle(VendorMessenger $messenger, OrderMessages $messages, OrderButtons $buttons): void
    {
        $vendor = $this->order->vendor;

        $messenger->sendInteractive($vendor, $this->order->customer_phone_number, $buttons->forCustomer($this->order, $messages->statusForCustomer($this->order, $vendor, $this->reason)), orderId: $this->order->id);
    }
}

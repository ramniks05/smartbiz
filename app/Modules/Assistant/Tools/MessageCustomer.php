<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Ordering\Actions\MessageCustomer as SendMessageToCustomer;
use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class MessageCustomer implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private SendMessageToCustomer $sendMessageToCustomer,
    ) {}

    public function description(): Stringable|string
    {
        return 'Send a WhatsApp message from the shop to the customer of an order, e.g. "15 minute mein pahunch jayega" or "Paneer khatam hai, Matar Paneer chalega?". Use it only when the member asks to tell the customer something.';
    }

    public function handle(Request $request): Stringable|string
    {
        $validated = $request->validate([
            'order_number' => ['required', 'integer'],
            'message' => ['required', 'string', 'max:900'],
        ]);

        $order = Order::query()
            ->where('vendor_id', $this->vendor->id)
            ->where('order_number', $validated['order_number'])
            ->first();

        if ($order === null) {
            return "No order #{$validated['order_number']} exists in this shop.";
        }

        return $this->sendMessageToCustomer->handle($order, $validated['message'], $this->member)
            ? "Sent to {$order->customer_name} (order #{$order->order_number})."
            : "The message could not be delivered. Ask the member to call the customer on +{$order->customer_phone_number}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->integer()->description('The order number, e.g. 12 for order #12')->required(),
            'message' => $schema->string()->description('The message for the customer, in the language the member used')->required(),
        ];
    }
}

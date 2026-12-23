<?php

namespace App\Modules\Assistant\Tools;

use App\Modules\Ordering\Actions\ChangeOrderStatus;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateOrderStatus implements Tool
{
    public function __construct(
        private Vendor $vendor,
        private VendorMember $member,
        private ChangeOrderStatus $changeOrderStatus,
    ) {}

    public function description(): Stringable|string
    {
        return 'Move an order to a new status; the customer is told on WhatsApp automatically. accepted/rejected answer a new order, ready = food is ready, out_for_delivery = sent with the rider (delivery orders only), completed = handed over and paid, cancelled = cancelled after accepting.';
    }

    public function handle(Request $request): Stringable|string
    {
        $statuses = array_map(fn (OrderStatus $status): string => $status->value, $this->settableStatuses());

        $validated = $request->validate([
            'order_number' => ['required', 'integer'],
            'status' => ['required', Rule::in($statuses)],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $order = Order::query()
            ->where('vendor_id', $this->vendor->id)
            ->where('order_number', $validated['order_number'])
            ->first();

        if ($order === null) {
            return "No order #{$validated['order_number']} exists in this shop.";
        }

        try {
            $this->changeOrderStatus->handle($order, OrderStatus::from($validated['status']), $this->member, $validated['reason'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        }

        return "Order #{$order->order_number} is now {$order->status->value}. The customer has been informed.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->integer()->description('The order number, e.g. 12 for order #12')->required(),
            'status' => $schema->string()->enum(array_map(fn (OrderStatus $status): string => $status->value, $this->settableStatuses()))->required(),
            'reason' => $schema->string()->description('Optional short reason shown to the customer, mainly for rejected or cancelled'),
        ];
    }

    /**
     * @return list<OrderStatus>
     */
    private function settableStatuses(): array
    {
        return array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $status): bool => $status !== OrderStatus::Placed));
    }
}

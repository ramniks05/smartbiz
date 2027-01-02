<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Shared\Support\Money;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use Illuminate\Support\Str;

/**
 * WhatsApp reply buttons for orders. The portal does not let us set button
 * IDs, so each title names its action and order (e.g. "✅ Accept #12") and
 * the tapped title, which comes back as the message text, is parsed again.
 */
class OrderButtons
{
    public const CUSTOMER_ORDER_STATUS = '📦 Order status';

    public const CUSTOMER_NEW_ORDER = '🛒 Naya order';

    public const CUSTOMER_NEW_ORDER_EN = '🛒 New order';

    private const MAX_BODY_LENGTH = 1000;

    private const MAX_BUTTONS = 3;

    /**
     * @var array<string, array{0: string, 1: string}> status => [emoji, word]
     */
    private const OWNER_ACTIONS = [
        'accepted' => ['✅', 'Accept'],
        'rejected' => ['❌', 'Reject'],
        'ready' => ['🍳', 'Ready'],
        'out_for_delivery' => ['🛵', 'Bhej diya'],
        'completed' => ['✔️', 'Done'],
        'cancelled' => ['🚫', 'Cancel'],
    ];

    /**
     * The order's next steps for the shop, as buttons under the given text,
     * or null when the order is finished.
     */
    public function forOwner(Order $order, string $body, ?string $headerText = null): ?InteractiveMessage
    {
        $titles = array_map(fn (OrderStatus $status): string => $this->ownerTitle($order, $status), $this->ownerActions($order));

        if ($titles === []) {
            return null;
        }

        return InteractiveMessage::buttons(Str::limit($body, self::MAX_BODY_LENGTH), $titles, $headerText, 'Button dabaiye ya likhiye');
    }

    /**
     * A tapped or typed order action: "✅ Accept #12", "accept 12", or just
     * "accept", whose order then comes from a swipe-reply or is asked for.
     *
     * @return array{order_number: int|null, status: OrderStatus}|null
     */
    public function parseOwnerAction(string $text): ?array
    {
        $words = implode('|', array_map(fn (array $action): string => preg_quote($action[1], '/'), self::OWNER_ACTIONS));

        if (! preg_match('/^\W*('.$words.')(?:\s*#?\s*(\d+))?\s*$/iu', trim($text), $matches)) {
            return null;
        }

        foreach (self::OWNER_ACTIONS as $status => [, $word]) {
            if (strcasecmp($word, $matches[1]) === 0) {
                return ['order_number' => isset($matches[2]) ? (int) $matches[2] : null, 'status' => OrderStatus::from($status)];
            }
        }

        return null;
    }

    /**
     * Asks which order an action without a number is for: one button per
     * order when they fit, otherwise the orders to type a number for.
     *
     * @param  list<Order>  $orders
     */
    public function whichOrder(array $orders, OrderStatus $status): InteractiveMessage|string
    {
        [, $word] = self::OWNER_ACTIONS[$status->value];
        $lines = array_map(
            fn (Order $order): string => "• *#{$order->order_number}* {$order->customer_name} · ".Money::format($order->total_paise).' · '.$order->status->label(),
            $orders,
        );
        $question = "Kaunsa order *{$word}* karna hai?\n".implode("\n", $lines);

        if (count($orders) <= self::MAX_BUTTONS) {
            return InteractiveMessage::buttons(Str::limit($question, self::MAX_BODY_LENGTH), array_map(fn (Order $order): string => $this->ownerTitle($order, $status), $orders));
        }

        return Str::limit($question, self::MAX_BODY_LENGTH)."\n\nNumber ke saath likhiye, jaise: *{$word} {$orders[0]->order_number}*, ya order wale message par swipe karke *{$word}* likhiye.";
    }

    /**
     * Status (and, until the shop accepts, cancel) for an open order;
     * "Naya order" once it is finished.
     */
    public function forCustomer(Order $order, string $body, string $language = CustomerLanguage::Hindi): InteractiveMessage
    {
        $newOrder = $language === CustomerLanguage::English ? self::CUSTOMER_NEW_ORDER_EN : self::CUSTOMER_NEW_ORDER;
        $titles = match (true) {
            $order->status === OrderStatus::Placed => [self::CUSTOMER_ORDER_STATUS, "❌ Order cancel #{$order->order_number}"],
            in_array($order->status, OrderStatus::open(), true) => [self::CUSTOMER_ORDER_STATUS],
            default => [$newOrder],
        };

        return InteractiveMessage::buttons(Str::limit($body, self::MAX_BODY_LENGTH), $titles);
    }

    public function isCustomerNewOrder(?string $text): bool
    {
        return $this->isCustomerButton($text, self::CUSTOMER_NEW_ORDER)
            || $this->isCustomerButton($text, self::CUSTOMER_NEW_ORDER_EN);
    }

    /**
     * The order number in a customer's "❌ Order cancel #12" button.
     */
    public function parseCustomerCancel(?string $text): ?int
    {
        return preg_match('/^\W*order cancel\s*#(\d+)\s*$/iu', trim((string) $text), $matches) ? (int) $matches[1] : null;
    }

    public function isCustomerButton(?string $text, string $title): bool
    {
        return $text !== null && strcasecmp($this->withoutEmoji($text), $this->withoutEmoji($title)) === 0;
    }

    /**
     * @return list<OrderStatus>
     */
    private function ownerActions(Order $order): array
    {
        $actions = array_values(array_filter(
            $order->status->nextStatuses(),
            fn (OrderStatus $status): bool => $status !== OrderStatus::OutForDelivery || $order->fulfilment === Fulfilment::Delivery,
        ));

        if (count($actions) > self::MAX_BUTTONS || $order->status === OrderStatus::Placed) {
            $actions = array_values(array_filter($actions, fn (OrderStatus $status): bool => $status !== OrderStatus::Cancelled));
        }

        return array_slice($actions, 0, self::MAX_BUTTONS);
    }

    private function ownerTitle(Order $order, OrderStatus $status): string
    {
        [$emoji, $word] = self::OWNER_ACTIONS[$status->value];

        return "{$emoji} {$word} #{$order->order_number}";
    }

    private function withoutEmoji(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', '', $text));
    }
}

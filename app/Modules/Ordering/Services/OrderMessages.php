<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Shared\Support\Money;
use App\Modules\Vendor\Models\Vendor;
use Illuminate\Support\Str;

/**
 * The WhatsApp texts customers and shop owners receive about orders.
 */
class OrderMessages
{
    public function placedForCustomer(Order $order, Vendor $vendor): string
    {
        return implode("\n", [
            "✅ *Order #{$order->order_number} mil gaya!*",
            '',
            $this->itemLines($order),
            ...$this->totalLines($order),
            '',
            $this->fulfilmentLine($order),
            'Payment: Cash on Delivery',
            '',
            "{$vendor->business_name} jaldi hi aapka order confirm karega. 🙏",
            'Galti se order ho gaya? Shop ke confirm karne se pehle neeche *Order cancel* dabaiye.',
        ]);
    }

    public function placedForOwner(Order $order): string
    {
        return implode("\n", [
            "🛎️ *Naya order #{$order->order_number}*",
            "Customer: {$order->customer_name} (+{$order->customer_phone_number})",
            '',
            $this->itemLines($order),
            ...$this->totalLines($order),
            '',
            $this->fulfilmentLine($order),
            ...($order->notes !== null ? ["Note: {$order->notes}"] : []),
            'Payment: Cash on Delivery',
        ]);
    }

    /**
     * A customer's message about their open order, passed on to the shop.
     */
    public function customerNoteForOwner(Order $order, string $note): string
    {
        return implode("\n", [
            OrderConversation::CUSTOMER_NOTE_PREFIX."*Order #{$order->order_number} · {$order->customer_name}*",
            Str::limit(trim($note), 900),
            '',
            '↩️ Jawab dene ke liye is message par swipe karke reply kijiye, jawab customer ko jayega.',
        ]);
    }

    public function shopMessageForCustomer(Order $order, Vendor $vendor, string $message): string
    {
        return "🏪 *{$vendor->business_name}* · Order #{$order->order_number}\n".Str::limit(trim($message), 900);
    }

    public function noteForwardedForCustomer(Vendor $vendor): string
    {
        return OrderConversation::NOTE_FORWARDED_PREFIX." *{$vendor->business_name}* ko bhej diya hai. Jawab yahin aayega.";
    }

    public function cancelledByCustomerForOwner(Order $order): string
    {
        return "🚫 Customer {$order->customer_name} ne order #{$order->order_number} cancel kar diya. Ise banane ki zaroorat nahi.";
    }

    public function cannotCancelForCustomer(Order $order, Vendor $vendor): string
    {
        $contact = filled($vendor->contact_phone) ? " Shop se baat karein: {$vendor->contact_phone}" : '';

        return "Order #{$order->order_number} ab {$order->status->label()} hai, isliye yahan se cancel nahi ho sakta.{$contact}";
    }

    public function statusForOwner(Order $order): string
    {
        $number = "#{$order->order_number}";

        $message = match ($order->status) {
            OrderStatus::Accepted => "✅ Order {$number} accept ho gaya.",
            OrderStatus::Rejected => "❌ Order {$number} reject kar diya.",
            OrderStatus::Ready => "🍳 Order {$number} ready mark ho gaya.",
            OrderStatus::OutForDelivery => "🛵 Order {$number} delivery ke liye nikal gaya.",
            OrderStatus::Completed => "✔️ Order {$number} poora hua. ".Money::format($order->total_paise).' cash lena na bhoolein.',
            OrderStatus::Cancelled => "🚫 Order {$number} cancel kar diya.",
            OrderStatus::Placed => "Order {$number} naya hai.",
        };

        return "{$message} Customer ko bata diya hai.";
    }

    public function statusForCustomer(Order $order, Vendor $vendor, ?string $reason = null): string
    {
        $number = "#{$order->order_number}";

        $message = match ($order->status) {
            OrderStatus::Accepted => "👨‍🍳 Aapka order {$number} confirm ho gaya hai! {$vendor->business_name} ise taiyaar kar raha hai.",
            OrderStatus::Rejected => "😔 Maaf kijiye, {$vendor->business_name} abhi aapka order {$number} nahi le sakta.",
            OrderStatus::Ready => $order->fulfilment === Fulfilment::Pickup
                ? "🎉 Aapka order {$number} taiyaar hai! Aap pickup kar sakte hain. Payment: ".Money::format($order->total_paise).' cash.'
                : "🎉 Aapka order {$number} taiyaar hai aur jaldi nikalne wala hai.",
            OrderStatus::OutForDelivery => "🛵 Aapka order {$number} delivery ke liye nikal chuka hai. Payment: ".Money::format($order->total_paise).' cash.',
            OrderStatus::Completed => "🙏 Order {$number} poora hua. {$vendor->business_name} se order karne ke liye shukriya!",
            OrderStatus::Cancelled => "❌ Aapka order {$number} cancel kar diya gaya hai.",
            OrderStatus::Placed => "Aapka order {$number} mil gaya hai.",
        };

        return filled($reason) ? "{$message}\nKaaran: {$reason}" : $message;
    }

    private function itemLines(Order $order): string
    {
        return $order->items
            ->map(fn (OrderItem $item): string => "{$item->quantity} x {$item->name} = ".Money::format($item->line_total_paise))
            ->implode("\n");
    }

    /**
     * @return list<string>
     */
    private function totalLines(Order $order): array
    {
        $lines = [];

        if ($order->delivery_fee_paise > 0) {
            $lines[] = 'Delivery: '.Money::format($order->delivery_fee_paise);
        }

        $lines[] = '*Total: '.Money::format($order->total_paise).'*';

        return $lines;
    }

    private function fulfilmentLine(Order $order): string
    {
        return $order->fulfilment === Fulfilment::Delivery
            ? "Delivery: {$order->delivery_address}"
            : 'Pickup: dukaan se';
    }
}

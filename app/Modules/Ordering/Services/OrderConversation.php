<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Models\Order;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Illuminate\Support\Str;

/**
 * Ties WhatsApp messages to orders, so several orders can be handled at
 * once: every message about an order is stored with it, and a member who
 * swipe-replies to one is understood to mean that order.
 */
class OrderConversation
{
    public const CUSTOMER_NOTE_PREFIX = '💬 ';

    public const NOTE_FORWARDED_PREFIX = '✅ Aapka message';

    public const NOTE_FORWARDED_PREFIX_EN = '✅ Your message has been sent to';

    /**
     * Small talk that needs no answer from the shop.
     *
     * @var list<string>
     */
    private const ACKNOWLEDGEMENTS = ['ok', 'okay', 'k', 'thanks', 'thank you', 'thankyou', 'ok thanks', 'ok thank you', 'theek hai', 'thik hai', 'ji', 'haan', 'done', 'shukriya', 'dhanyawad'];

    /**
     * @var list<string>
     */
    private const GREETINGS = ['hi', 'hii', 'hello', 'hey', 'namaste', 'menu', 'order'];

    /**
     * The message a member swiped to reply to, when it was about an order.
     */
    public function repliedMessage(InboundEvent $event): ?OutboundMessage
    {
        if ($event->replied_to_message_id === null || $event->interactive_reply_id !== null || $event->vendor_id === null) {
            return null;
        }

        return OutboundMessage::query()
            ->where('vendor_id', $event->vendor_id)
            ->where('whatsapp_message_id', $event->replied_to_message_id)
            ->whereNotNull('order_id')
            ->first();
    }

    public function repliedOrder(InboundEvent $event): ?Order
    {
        $orderId = $this->repliedMessage($event)?->order_id;

        return $orderId === null ? null : Order::query()->find($orderId);
    }

    public function isCustomerNote(OutboundMessage $message): bool
    {
        return str_starts_with($message->body, self::CUSTOMER_NOTE_PREFIX);
    }

    /**
     * Whether a customer's text is meant for the shop, rather than a greeting
     * (which gets the order link) or a plain "ok" / "thanks".
     */
    public function isNoteForShop(?string $text, string $shopCode): bool
    {
        $words = $this->normalise($text);

        return $words !== ''
            && ! in_array($words, [...self::GREETINGS, ...self::ACKNOWLEDGEMENTS], true)
            && ! str_contains($words, mb_strtolower($shopCode));
    }

    /**
     * "ok", "thanks" or just an emoji such as 👍.
     */
    public function isAcknowledgement(?string $text): bool
    {
        $words = $this->normalise($text);

        return in_array($words, self::ACKNOWLEDGEMENTS, true) || ($words === '' && filled($text));
    }

    private function normalise(?string $text): string
    {
        return Str::squish(mb_strtolower((string) preg_replace('/[^\p{L}\p{N}\s]/u', '', (string) $text)));
    }
}

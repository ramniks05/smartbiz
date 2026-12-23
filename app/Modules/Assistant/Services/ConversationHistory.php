<?php

namespace App\Modules\Assistant\Services;

use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;

/**
 * Rebuilds a WhatsApp conversation between one phone and one shop from
 * stored inbound events and our replies, limited to WhatsApp's 24-hour
 * customer window.
 */
class ConversationHistory
{
    private const MAX_MESSAGES = 20;

    /**
     * @return list<Message> Oldest first, excluding the given current event.
     */
    public function forPhone(int $vendorId, string $phoneNumber, InboundEvent $currentEvent): array
    {
        $since = now()->subDay();

        $incoming = InboundEvent::query()
            ->where('vendor_id', $vendorId)
            ->where('sender_phone_number', $phoneNumber)
            ->where('event_type', InboundEventType::Message)
            ->whereNotNull('body')
            ->whereKeyNot($currentEvent->getKey())
            ->where('created_at', '>=', $since)
            ->latest('id')
            ->limit(self::MAX_MESSAGES)
            ->get(['body', 'created_at'])
            ->map(fn (InboundEvent $event): array => [$event->created_at, new UserMessage($event->body)]);

        $outgoing = OutboundMessage::query()
            ->where('vendor_id', $vendorId)
            ->where('recipient_phone_number', $phoneNumber)
            ->where('created_at', '>=', $since)
            ->latest('id')
            ->limit(self::MAX_MESSAGES)
            ->get(['body', 'created_at'])
            ->map(fn (OutboundMessage $message): array => [$message->created_at, new AssistantMessage($message->body)]);

        return $incoming->concat($outgoing)
            ->sortBy(fn (array $entry) => $entry[0])
            ->take(-self::MAX_MESSAGES)
            ->map(fn (array $entry): Message => $entry[1])
            ->values()
            ->all();
    }
}

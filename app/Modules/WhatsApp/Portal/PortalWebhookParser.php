<?php

namespace App\Modules\WhatsApp\Portal;

use App\Modules\Shared\Support\PhoneNumber;
use App\Modules\WhatsApp\Enums\InboundEventType;
use InvalidArgumentException;

/**
 * Converts a portal webhook delivery into InboundEvent attributes. The
 * portal summary lacks the ID of a tapped button or list row, so that is
 * read from the original Meta payload it forwards alongside.
 */
class PortalWebhookParser
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null Null when the delivery carries no message.
     */
    public function parse(array $payload): ?array
    {
        $message = $payload['message'] ?? null;

        if (! is_array($message)) {
            return null;
        }

        $metaValue = data_get($payload, 'whatsapp_webhook_payload.entry.0.changes.0.value', []);
        $isNewMessage = (bool) ($message['is_new_message'] ?? false);

        $whatsAppMessageId = $this->stringOrNull($message['whatsapp_message_id'] ?? null);

        return [
            'event_type' => $isNewMessage ? InboundEventType::Message : InboundEventType::Status,
            'whatsapp_message_id' => $whatsAppMessageId,
            'message_dedupe_key' => $isNewMessage ? $whatsAppMessageId : null,
            'receiving_phone_number_id' => $this->stringOrNull($message['whatsapp_business_phone_number_id'] ?? data_get($metaValue, 'metadata.phone_number_id')),
            'sender_phone_number' => $this->senderPhone($payload['contact']['phone_number'] ?? null),
            'sender_name' => $this->senderName($payload['contact'] ?? []),
            'portal_contact_uid' => $payload['contact']['uid'] ?? null,
            'replied_to_message_id' => $this->stringOrNull($message['replied_to_whatsapp_message_id'] ?? data_get($metaValue, 'messages.0.context.id')),
            'body' => $this->stringOrNull($message['body'] ?? null) ?? ($isNewMessage ? $this->interactiveReplyTitle(data_get($metaValue, 'messages.0', [])) : null),
            'interactive_reply_id' => $isNewMessage ? $this->interactiveReplyId(data_get($metaValue, 'messages.0', [])) : null,
            'media' => is_array($message['media'] ?? null) && ($message['media']['type'] ?? null) !== null ? $message['media'] : null,
            'delivery_status' => $this->stringOrNull($message['status'] ?? data_get($metaValue, 'statuses.0.status')),
            'payload' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $metaMessage
     */
    private function interactiveReplyId(array $metaMessage): ?string
    {
        return $this->stringOrNull(match ($metaMessage['type'] ?? null) {
            'interactive' => data_get($metaMessage, 'interactive.button_reply.id') ?? data_get($metaMessage, 'interactive.list_reply.id'),
            'button' => data_get($metaMessage, 'button.payload'),
            default => null,
        });
    }

    /**
     * @param  array<string, mixed>  $metaMessage
     */
    private function interactiveReplyTitle(array $metaMessage): ?string
    {
        return $this->stringOrNull(match ($metaMessage['type'] ?? null) {
            'interactive' => data_get($metaMessage, 'interactive.button_reply.title') ?? data_get($metaMessage, 'interactive.list_reply.title'),
            'button' => data_get($metaMessage, 'button.text'),
            default => null,
        });
    }

    /**
     * @param  array<string, mixed>  $contact
     */
    private function senderName(array $contact): ?string
    {
        $name = trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? ''));

        return $name === '' ? null : $name;
    }

    private function senderPhone(mixed $phoneNumber): ?string
    {
        if (! is_scalar($phoneNumber) || (string) $phoneNumber === '') {
            return null;
        }

        try {
            return PhoneNumber::normalize((string) $phoneNumber);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}

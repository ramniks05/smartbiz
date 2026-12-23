<?php

namespace App\Modules\WhatsApp\Portal;

use App\Modules\WhatsApp\Contracts\WhatsAppSender;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Data\TemplateMessage;
use App\Modules\WhatsApp\Enums\MediaType;

/**
 * Sends WhatsApp messages through the existing Digital Creatorss portal API.
 */
class PortalWhatsAppSender implements WhatsAppSender
{
    public function __construct(private PortalHttpClient $client) {}

    public function sendText(PortalCredentials $credentials, string $toPhoneNumber, string $body): array
    {
        return $this->client->post($credentials, 'contact/send-message', [
            'phone_number' => $toPhoneNumber,
            'message_body' => $body,
        ]);
    }

    public function sendTemplate(PortalCredentials $credentials, string $toPhoneNumber, TemplateMessage $template): array
    {
        return $this->client->post($credentials, 'contact/send-template-message', [
            'phone_number' => $toPhoneNumber,
            ...$template->toPayload(),
        ]);
    }

    public function sendMedia(PortalCredentials $credentials, string $toPhoneNumber, MediaType $type, string $mediaUrl, ?string $caption = null, ?string $fileName = null): array
    {
        return $this->client->post($credentials, 'contact/send-media-message', array_filter([
            'phone_number' => $toPhoneNumber,
            'media_type' => $type->value,
            'media_url' => $mediaUrl,
            'caption' => $caption,
            'file_name' => $fileName,
        ], fn (?string $value): bool => $value !== null));
    }

    public function sendInteractive(PortalCredentials $credentials, string $toPhoneNumber, InteractiveMessage $message): array
    {
        return $this->client->post($credentials, 'contact/send-interactive-message', [
            'phone_number' => $toPhoneNumber,
            ...$message->toPayload(),
        ]);
    }
}

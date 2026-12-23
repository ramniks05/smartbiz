<?php

namespace App\Modules\WhatsApp\Contracts;

use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Data\TemplateMessage;
use App\Modules\WhatsApp\Enums\MediaType;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;

/**
 * Sends are never retried automatically: a resend could deliver a message twice.
 */
interface WhatsAppSender
{
    /**
     * Send free-form text; WhatsApp only delivers it within 24 hours of the customer's last message.
     *
     * @return array<string, mixed> The decoded provider response.
     *
     * @throws PortalRequestFailedException
     */
    public function sendText(PortalCredentials $credentials, string $toPhoneNumber, string $body): array;

    /**
     * Send a pre-approved template; required for business-initiated messages outside the 24-hour window.
     *
     * @return array<string, mixed>
     *
     * @throws PortalRequestFailedException
     */
    public function sendTemplate(PortalCredentials $credentials, string $toPhoneNumber, TemplateMessage $template): array;

    /**
     * @return array<string, mixed>
     *
     * @throws PortalRequestFailedException
     */
    public function sendMedia(PortalCredentials $credentials, string $toPhoneNumber, MediaType $type, string $mediaUrl, ?string $caption = null, ?string $fileName = null): array;

    /**
     * Send reply buttons, a list menu or a link button (within the 24-hour window).
     *
     * @return array<string, mixed>
     *
     * @throws PortalRequestFailedException
     */
    public function sendInteractive(PortalCredentials $credentials, string $toPhoneNumber, InteractiveMessage $message): array;
}

<?php

namespace App\Modules\WhatsApp\Portal;

use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;

/**
 * Switches the portal's own AI bot on or off for one contact. The portal's
 * reply bot cannot be switched through the API for the account owner.
 */
class PortalContactBots
{
    /**
     * The portal's answer when the contact already has the requested setting.
     */
    private const ALREADY_SET = 'Nothing to update';

    public function __construct(private PortalHttpClient $client) {}

    /**
     * @throws PortalRequestFailedException
     */
    public function setAiBot(PortalCredentials $credentials, string $phoneNumber, bool $enabled): void
    {
        try {
            $this->client->post($credentials, 'contact/update/'.rawurlencode($phoneNumber), [
                'enable_ai_bot' => $enabled,
            ]);
        } catch (PortalRequestFailedException $exception) {
            if (! str_contains((string) ($exception->responseBody['message'] ?? ''), self::ALREADY_SET)) {
                throw $exception;
            }
        }
    }
}

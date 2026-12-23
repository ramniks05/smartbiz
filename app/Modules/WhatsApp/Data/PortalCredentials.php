<?php

namespace App\Modules\WhatsApp\Data;

/**
 * API access to one vendor account in the Digital Creatorss WhatsApp portal.
 * Without a sender phone number ID the portal uses the account's default number.
 */
final readonly class PortalCredentials
{
    public function __construct(
        public string $vendorUid,
        #[\SensitiveParameter] public string $apiToken,
        public ?string $fromPhoneNumberId = null,
    ) {}
}

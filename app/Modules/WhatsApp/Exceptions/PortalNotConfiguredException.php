<?php

namespace App\Modules\WhatsApp\Exceptions;

use LogicException;

class PortalNotConfiguredException extends LogicException
{
    public static function forCentralNumber(): self
    {
        return new self('PORTAL_VENDOR_UID and PORTAL_API_TOKEN must be set to send from the central number.');
    }

    public static function forChannel(int $channelId): self
    {
        return new self("Vendor channel [{$channelId}] has no portal vendor UID or API token.");
    }
}

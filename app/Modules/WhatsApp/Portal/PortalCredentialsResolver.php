<?php

namespace App\Modules\WhatsApp\Portal;

use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Exceptions\PortalNotConfiguredException;

/**
 * Picks the portal account and sender number a message must go out from:
 * the central account for shared-number vendors, the vendor's own otherwise.
 */
class PortalCredentialsResolver
{
    public function central(): PortalCredentials
    {
        $vendorUid = config('smartbiz.portal.vendor_uid');
        $apiToken = config('smartbiz.portal.api_token');

        if (blank($vendorUid) || blank($apiToken)) {
            throw PortalNotConfiguredException::forCentralNumber();
        }

        return new PortalCredentials($vendorUid, $apiToken, config('smartbiz.whatsapp.central_phone_number_id') ?: null);
    }

    public function forChannel(VendorChannel $channel): PortalCredentials
    {
        if ($channel->type === ChannelType::Central) {
            return $this->central();
        }

        if (blank($channel->portal_vendor_reference) || blank($channel->portal_api_token)) {
            throw PortalNotConfiguredException::forChannel($channel->id);
        }

        return new PortalCredentials($channel->portal_vendor_reference, $channel->portal_api_token, $channel->whatsapp_phone_number_id);
    }
}

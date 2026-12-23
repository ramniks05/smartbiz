<?php

namespace App\Modules\Vendor\Services;

use App\Modules\Tenancy\VendorScope;
use App\Modules\Vendor\Data\InboundVendorResolution;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides which vendor an inbound WhatsApp message is meant for, using only
 * server-side data: the receiving phone number ID and, on the central
 * number, a shop code found in the message text.
 */
class InboundVendorResolver
{
    /**
     * Returns null when the receiving number belongs to neither the central
     * number nor any active dedicated vendor channel.
     */
    public function resolve(string $receivingPhoneNumberId, ?string $messageText = null): ?InboundVendorResolution
    {
        if ($receivingPhoneNumberId === (string) config('smartbiz.whatsapp.central_phone_number_id')) {
            return new InboundVendorResolution(ChannelType::Central, $this->findCentralVendor($messageText));
        }

        $channel = VendorChannel::withoutGlobalScope(VendorScope::class)
            ->with('vendor')
            ->where('type', ChannelType::Dedicated)
            ->where('whatsapp_phone_number_id', $receivingPhoneNumberId)
            ->where('is_active', true)
            ->whereHas('vendor', fn (Builder $query) => $query->active())
            ->first();

        return $channel === null ? null : new InboundVendorResolution(ChannelType::Dedicated, $channel->vendor);
    }

    public function extractShopCode(?string $messageText): ?string
    {
        if ($messageText === null) {
            return null;
        }

        $prefix = preg_quote((string) config('smartbiz.shop_code_prefix'), '/');

        if (preg_match("/\b({$prefix}\d{4,})\b/i", $messageText, $matches) !== 1) {
            return null;
        }

        return mb_strtoupper($matches[1]);
    }

    private function findCentralVendor(?string $messageText): ?Vendor
    {
        $shopCode = $this->extractShopCode($messageText);

        if ($shopCode === null) {
            return null;
        }

        return Vendor::active()
            ->where('shop_code', $shopCode)
            ->whereHas('channels', fn (Builder $query) => $query
                ->withoutGlobalScope(VendorScope::class)
                ->where('type', ChannelType::Central)
                ->where('is_active', true))
            ->first();
    }
}

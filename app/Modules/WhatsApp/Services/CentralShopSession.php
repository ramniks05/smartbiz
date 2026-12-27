<?php

namespace App\Modules\WhatsApp\Services;

use App\Modules\Vendor\Models\Vendor;
use Illuminate\Support\Facades\Cache;

/**
 * The shop a sender is talking to on the central number. Writing a shop code
 * opens it, and it stays open while they keep writing; after a quiet spell
 * their messages are left to the central account's own bots again.
 */
class CentralShopSession
{
    public const MINUTES_OPEN = 30;

    public function open(string $phoneNumber, Vendor $vendor): void
    {
        Cache::put($this->key($phoneNumber), $vendor->id, now()->addMinutes(self::MINUTES_OPEN));
    }

    /**
     * The open shop, kept open for another spell.
     */
    public function shopFor(string $phoneNumber): ?Vendor
    {
        $vendorId = Cache::get($this->key($phoneNumber));
        $vendor = $vendorId === null ? null : Vendor::active()->find($vendorId);

        if ($vendor === null) {
            Cache::forget($this->key($phoneNumber));

            return null;
        }

        $this->open($phoneNumber, $vendor);

        return $vendor;
    }

    private function key(string $phoneNumber): string
    {
        return "central-shop-session:{$phoneNumber}";
    }
}

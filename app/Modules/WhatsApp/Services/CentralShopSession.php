<?php

namespace App\Modules\WhatsApp\Services;

use App\Modules\Vendor\Models\Vendor;
use Illuminate\Support\Facades\Cache;

/**
 * The shop a sender is talking to on the central number. Writing a shop code
 * opens it, and it stays open while they keep writing; "exit" or a quiet
 * spell hands them back to the central account's own bots.
 *
 * The portal's AI bot is paused for the sender while a shop talks to them,
 * so they do not get two answers; it is remembered here until resumed.
 */
class CentralShopSession
{
    public const MINUTES_OPEN = 30;

    public const EXIT_WORD = 'exit';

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
            $this->close($phoneNumber);

            return null;
        }

        $this->open($phoneNumber, $vendor);

        return $vendor;
    }

    public function isOpen(string $phoneNumber): bool
    {
        return Cache::has($this->key($phoneNumber));
    }

    public function close(string $phoneNumber): void
    {
        Cache::forget($this->key($phoneNumber));
    }

    public function isExit(?string $text): bool
    {
        return mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N} ]/u', '', (string) $text))) === self::EXIT_WORD;
    }

    public function isPortalAiPaused(string $phoneNumber): bool
    {
        return Cache::has($this->portalAiKey($phoneNumber));
    }

    public function rememberPortalAiPaused(string $phoneNumber): void
    {
        Cache::forever($this->portalAiKey($phoneNumber), true);
    }

    public function forgetPortalAiPaused(string $phoneNumber): void
    {
        Cache::forget($this->portalAiKey($phoneNumber));
    }

    private function key(string $phoneNumber): string
    {
        return "central-shop-session:{$phoneNumber}";
    }

    private function portalAiKey(string $phoneNumber): string
    {
        return "central-portal-ai-paused:{$phoneNumber}";
    }
}

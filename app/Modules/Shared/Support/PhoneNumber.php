<?php

namespace App\Modules\Shared\Support;

use InvalidArgumentException;

/**
 * Normalizes phone numbers to the digits-only international format that
 * WhatsApp uses for sender IDs (e.g. "919876543210").
 */
final class PhoneNumber
{
    public static function normalize(string $rawNumber, ?string $defaultCountryCode = null): string
    {
        $countryCode = $defaultCountryCode ?? (string) config('smartbiz.default_country_code');

        $digits = preg_replace('/\D+/', '', $rawNumber) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            $digits = $countryCode.$digits;
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new InvalidArgumentException("Invalid phone number [{$rawNumber}].");
        }

        return $digits;
    }
}

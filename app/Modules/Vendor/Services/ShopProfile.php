<?php

namespace App\Modules\Vendor\Services;

use App\Modules\Vendor\Models\Vendor;
use Illuminate\Validation\ValidationException;

/**
 * Facebook and Instagram profile links saved on a shop, used on the
 * catalogue and when a product is shared.
 */
class ShopProfile
{
    public function facebookUrl(Vendor $vendor): ?string
    {
        $url = $vendor->settings['facebook_url'] ?? null;

        return filled($url) ? (string) $url : null;
    }

    public function instagramUrl(Vendor $vendor): ?string
    {
        $url = $vendor->settings['instagram_url'] ?? null;

        return filled($url) ? (string) $url : null;
    }

    /**
     * @return list<string>
     */
    public function shareLines(Vendor $vendor): array
    {
        return array_values(array_filter([
            $this->instagramUrl($vendor) !== null ? 'Instagram: '.$this->instagramUrl($vendor) : null,
            $this->facebookUrl($vendor) !== null ? 'Facebook: '.$this->facebookUrl($vendor) : null,
        ]));
    }

    public function normalizeFacebook(?string $value): ?string
    {
        return $this->normalize($value, 'facebook_url', ['facebook.com', 'fb.com', 'fb.me'], 'facebook.com');
    }

    public function normalizeInstagram(?string $value): ?string
    {
        return $this->normalize($value, 'instagram_url', ['instagram.com'], 'instagram.com');
    }

    /**
     * @param  array{facebook_url?: ?string, instagram_url?: ?string}  $links
     */
    public function save(Vendor $vendor, array $links): void
    {
        $settings = $vendor->settings ?? [];

        if (array_key_exists('facebook_url', $links)) {
            $facebook = $this->normalizeFacebook($links['facebook_url']);

            if ($facebook === null) {
                unset($settings['facebook_url']);
            } else {
                $settings['facebook_url'] = $facebook;
            }
        }

        if (array_key_exists('instagram_url', $links)) {
            $instagram = $this->normalizeInstagram($links['instagram_url']);

            if ($instagram === null) {
                unset($settings['instagram_url']);
            } else {
                $settings['instagram_url'] = $instagram;
            }
        }

        $vendor->update(['settings' => $settings]);
    }

    /**
     * @param  list<string>  $allowedHosts
     */
    private function normalize(?string $value, string $field, array $allowedHosts, string $defaultHost): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $value = ltrim($value, '@');

        if (! str_contains($value, '.') && ! str_contains($value, '/')) {
            $value = 'https://'.$defaultHost.'/'.$value;
        } elseif (! preg_match('#^https?://#i', $value)) {
            $value = 'https://'.$value;
        }

        $host = mb_strtolower((string) parse_url($value, PHP_URL_HOST));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        if ($host === '' || ! in_array($host, $allowedHosts, true) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw ValidationException::withMessages([
                $field => 'Sahi '.$defaultHost.' link dijiye.',
            ]);
        }

        return $value;
    }
}

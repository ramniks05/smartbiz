<?php

namespace App\Modules\Catalog\Services;

use Illuminate\Support\Facades\Cache;

/**
 * A shop member asked to set a dish photo and still needs to send the image.
 * Captions and typed lines such as "Paneer Tikka ki photo" are recognised here.
 */
class DishPhotoRequest
{
    private const MINUTES_OPEN = 15;

    public function remember(int $vendorId, string $phoneNumber, int $productId): void
    {
        Cache::put($this->key($vendorId, $phoneNumber), $productId, now()->addMinutes(self::MINUTES_OPEN));
    }

    public function pendingProductId(int $vendorId, string $phoneNumber): ?int
    {
        $productId = Cache::get($this->key($vendorId, $phoneNumber));

        return is_numeric($productId) ? (int) $productId : null;
    }

    public function forget(int $vendorId, string $phoneNumber): void
    {
        Cache::forget($this->key($vendorId, $phoneNumber));
    }

    /**
     * The dish name in a typed request, or null when the line is not about a photo.
     */
    public function dishNameFromText(?string $text): ?string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        if (preg_match('/^(?:photo|image|tasveer|pic)\s+(?:of\s+|ki\s+)?(.+)$/iu', $text, $matches) === 1) {
            return $this->cleanName($matches[1]);
        }

        if (preg_match('/^(.+?)\s+(?:ki\s+)?(?:photo|tasveer|image|pic)(?:\s+(?:lagao|laga do|laga|badlo|update|change|set))?$/iu', $text, $matches) === 1) {
            return $this->cleanName($matches[1]);
        }

        return null;
    }

    /**
     * The dish name on a photo caption. A caption that is only the dish name
     * also counts, so an owner can send the photo with "Paneer Tikka".
     */
    public function dishNameFromCaption(?string $caption): ?string
    {
        $fromRequest = $this->dishNameFromText($caption);

        if ($fromRequest !== null) {
            return $fromRequest;
        }

        $caption = $this->cleanName((string) $caption);

        return $caption !== '' ? $caption : null;
    }

    public function asksForAnyPhoto(?string $text): bool
    {
        $word = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', '', (string) $text)));

        return in_array($word, ['photo', 'image', 'tasveer', 'dish photo', 'item photo'], true);
    }

    private function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    private function key(int $vendorId, string $phoneNumber): string
    {
        return "dish-photo:{$vendorId}:{$phoneNumber}";
    }
}

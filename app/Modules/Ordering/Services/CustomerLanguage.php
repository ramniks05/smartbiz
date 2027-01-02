<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Models\Customer;

/**
 * Picks Hindi or English for customer WhatsApp replies from the words they type.
 */
class CustomerLanguage
{
    public const Hindi = 'hi';

    public const English = 'en';

    /**
     * @var list<string>
     */
    private const HINGLISH_MARKERS = [
        'namaste', 'namaskar', 'dikhao', 'dikhana', 'chahiye', 'chahie', 'karna', 'karo',
        'kijiye', 'mujhe', 'mera', 'meri', 'aapka', 'aapki', 'kya', 'hai', 'hain',
        'nahi', 'nahin', 'bhejo', 'batao', 'kitna', 'lagega', 'bhaiya', 'haan', 'theek',
        'thik', 'shukriya', 'dhanyawad', 'kripya', 'jaldi',
    ];

    /**
     * @var list<string>
     */
    private const ENGLISH_MARKERS = [
        'hello', 'hey', 'please', 'thanks', 'thank', 'want', 'need', 'could', 'would',
        'can', 'price', 'available', 'delivery', 'pickup', 'catalogue', 'catalog',
        'good morning', 'good evening', 'good afternoon',
    ];

    public function detect(?string $text): ?string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        if (preg_match('/\p{Devanagari}/u', $text) === 1) {
            return self::Hindi;
        }

        $normalised = mb_strtolower((string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text));
        $normalised = trim((string) preg_replace('/\bdc\d{4,}\b/u', ' ', $normalised));
        $normalised = trim((string) preg_replace('/\s+/u', ' ', $normalised));

        if ($normalised === '') {
            return null;
        }

        foreach (self::HINGLISH_MARKERS as $marker) {
            if (preg_match('/\b'.preg_quote($marker, '/').'\b/u', $normalised) === 1) {
                return self::Hindi;
            }
        }

        if (in_array($normalised, ['hello', 'hey', 'hi', 'hii', 'good morning', 'good evening', 'good afternoon'], true)) {
            return self::English;
        }

        foreach (self::ENGLISH_MARKERS as $marker) {
            if (preg_match('/\b'.preg_quote($marker, '/').'\b/u', $normalised) === 1) {
                return self::English;
            }
        }

        if (preg_match('/\b(i|we|you|my|your|the|this|that|is|are|do|does)\b/u', $normalised) === 1) {
            return self::English;
        }

        return null;
    }

    public function remember(Customer $customer, ?string $text): string
    {
        $detected = $this->detect($text);

        if ($detected !== null && $customer->preferred_language !== $detected) {
            $customer->preferred_language = $detected;
        }

        return $this->of($customer);
    }

    public function of(?Customer $customer): string
    {
        return $customer?->preferred_language === self::English ? self::English : self::Hindi;
    }

    public function isEnglish(?Customer $customer): bool
    {
        return $this->of($customer) === self::English;
    }
}

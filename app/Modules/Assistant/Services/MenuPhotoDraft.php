<?php

namespace App\Modules\Assistant\Services;

use App\Modules\Shared\Support\Money;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The menu read from a member's photos, kept until they confirm or drop it.
 * Each further photo (e.g. page two) is added to the same draft. A draft is
 * a list of sections: {section, items: list of {name, price_rupees, description, properties}}.
 */
class MenuPhotoDraft
{
    public const CONFIRM = '✅ Menu add karo';

    public const CONFIRM_PRODUCT = '✅ Product add karo';

    public const DISCARD = '❌ Rehne do';

    private const HOURS_KEPT = 6;

    private const MAX_PRICE_RUPEES = 100000;

    private const MAX_PREVIEW_LENGTH = 3800;

    private const MAX_BODY_LENGTH = 1000;

    private const FOOD_PREFERENCE_ICONS = ['veg' => '🟢', 'non_veg' => '🔴', 'egg' => '🟡', 'vegan' => '🌱'];

    /**
     * Matches a tapped (or typed) draft button.
     */
    public function buttonFor(?string $text): ?string
    {
        $text = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N} ]/u', '', (string) $text)));

        return match ($text) {
            'menu add karo', 'product add karo' => self::CONFIRM,
            'rehne do' => self::DISCARD,
            default => null,
        };
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function get(int $vendorId, string $phoneNumber): ?array
    {
        return Cache::get($this->key($vendorId, $phoneNumber));
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>> The whole draft after adding these sections.
     */
    public function add(int $vendorId, string $phoneNumber, array $sections): array
    {
        $draft = $this->merge($this->get($vendorId, $phoneNumber) ?? [], $sections);

        Cache::put($this->key($vendorId, $phoneNumber), $draft, now()->addHours(self::HOURS_KEPT));

        return $draft;
    }

    public function forget(int $vendorId, string $phoneNumber): void
    {
        Cache::forget($this->key($vendorId, $phoneNumber));
    }

    /**
     * Turns the AI's answer into draft sections, dropping dishes without a
     * usable name or price and keeping only the template's own details.
     *
     * @param  array<string, mixed>  $menu
     * @param  list<string>  $propertyKeys
     * @return list<array<string, mixed>>
     */
    public function sectionsFrom(array $menu, array $propertyKeys, string $fallbackSection = 'Menu'): array
    {
        $sections = [];

        foreach ((array) ($menu['sections'] ?? []) as $section) {
            $items = [];

            foreach ((array) ($section['items'] ?? []) as $item) {
                $name = Str::limit(trim((string) ($item['name'] ?? '')), 250, '');
                $price = is_numeric($item['price_rupees'] ?? null) ? round((float) $item['price_rupees'], 2) : 0;

                if ($name === '' || $price < 1 || $price > self::MAX_PRICE_RUPEES) {
                    continue;
                }

                $items[] = [
                    'name' => $name,
                    'price_rupees' => $price == (int) $price ? (int) $price : $price,
                    'description' => filled($item['description'] ?? null) ? Str::limit(trim((string) $item['description']), 1000, '') : null,
                    'properties' => array_filter(
                        array_intersect_key((array) $item, array_flip($propertyKeys)),
                        fn (mixed $value): bool => $value !== null && $value !== '',
                    ),
                ];
            }

            if ($items !== []) {
                $sections[] = ['section' => Str::limit(trim((string) ($section['section'] ?? '')) ?: $fallbackSection, 100, ''), 'items' => $items];
            }
        }

        return $sections;
    }

    /**
     * The dish-by-dish preview, then the confirm buttons; one message when it fits.
     *
     * @param  list<array<string, mixed>>  $draft
     * @param  array{manage: string, manage_lower: string, confirm_add: string, price_example: string}  $copy
     * @return array{preview: ?string, buttons: InteractiveMessage}
     */
    public function messages(array $draft, array $copy): array
    {
        $itemCount = $this->itemCount($draft);
        $sectionCount = count($draft);
        $preview = $this->preview($draft, $copy);
        $confirmLabel = trim((string) preg_replace('/[^\p{L}\p{N} ]/u', '', $copy['confirm_add']));
        $prompt = "📋 *{$itemCount} items, {$sectionCount} sections* mile.\n"
            ."Sab sahi hai to *{$confirmLabel}* dabaiye. {$copy['manage']} ke aur pages hain to unki photo bhejiye, items isi list mein jud jayenge.\n"
            ."Price galat ho to add karne ke baad likhiye, jaise: *{$copy['price_example']}*.";

        if (mb_strlen($preview."\n\n".$prompt) <= self::MAX_BODY_LENGTH) {
            return ['preview' => null, 'buttons' => InteractiveMessage::buttons($preview."\n\n".$prompt, [$copy['confirm_add'], self::DISCARD])];
        }

        return ['preview' => $preview, 'buttons' => InteractiveMessage::buttons($prompt, [$copy['confirm_add'], self::DISCARD])];
    }

    /**
     * @param  list<array<string, mixed>>  $draft
     */
    public function itemCount(array $draft): int
    {
        return array_sum(array_map(fn (array $section): int => count($section['items']), $draft));
    }

    /**
     * @param  list<array<string, mixed>>  $draft
     * @param  array{manage_lower: string}  $copy
     */
    private function preview(array $draft, array $copy): string
    {
        $lines = ["🧾 *Photo se mila {$copy['manage_lower']}*"];
        $shown = 0;

        foreach ($draft as $section) {
            $sectionLines = ['', "*{$section['section']}*"];

            foreach ($section['items'] as $item) {
                $icon = self::FOOD_PREFERENCE_ICONS[$item['properties']['food_preference'] ?? ''] ?? '•';
                $sectionLines[] = "{$icon} {$item['name']} – ".Money::format((int) round($item['price_rupees'] * 100))
                    .($item['description'] !== null ? " ({$item['description']})" : '');
            }

            if (mb_strlen(implode("\n", [...$lines, ...$sectionLines])) > self::MAX_PREVIEW_LENGTH) {
                $lines[] = "\n…aur ".($this->itemCount($draft) - $shown).' items';

                break;
            }

            array_push($lines, ...$sectionLines);
            $shown += count($section['items']);
        }

        return implode("\n", $lines);
    }

    /**
     * Sections match ignoring case; a dish already in the draft is replaced by the newer reading.
     *
     * @param  list<array<string, mixed>>  $draft
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    private function merge(array $draft, array $sections): array
    {
        foreach ($sections as $section) {
            $sectionIndex = collect($draft)->search(fn (array $existing): bool => mb_strtolower($existing['section']) === mb_strtolower($section['section']));

            if ($sectionIndex === false) {
                $draft[] = ['section' => $section['section'], 'items' => []];
                $sectionIndex = array_key_last($draft);
            }

            foreach ($section['items'] as $item) {
                $draft = $this->withoutItem($draft, $item['name']);
                $draft[$sectionIndex]['items'][] = $item;
            }
        }

        return array_values(array_filter($draft, fn (array $section): bool => $section['items'] !== []));
    }

    /**
     * @param  list<array<string, mixed>>  $draft
     * @return list<array<string, mixed>>
     */
    private function withoutItem(array $draft, string $name): array
    {
        foreach ($draft as $index => $section) {
            $draft[$index]['items'] = array_values(array_filter(
                $section['items'],
                fn (array $item): bool => mb_strtolower($item['name']) !== mb_strtolower($name),
            ));
        }

        return $draft;
    }

    private function key(int $vendorId, string $phoneNumber): string
    {
        return "menu-photo-draft:{$vendorId}:{$phoneNumber}";
    }
}

<?php

namespace App\Modules\Assistant\Services;

use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Data\InteractiveMessage;

/**
 * The tap-to-choose options list a shop member gets when they greet the
 * assistant. Each row stands for a request the assistant then answers.
 */
class OwnerMenu
{
    private const GREETINGS = ['hi', 'hii', 'hello', 'helo', 'hey', 'namaste', 'namaskar', 'help', 'options', 'option', 'start', 'shuru'];

    /**
     * @var array<string, array{section: string, title: string, description: string, prompt: string, owner_only?: bool}>
     */
    private const ROWS = [
        'owner:open_orders' => ['section' => 'Orders', 'title' => '📋 Chalu orders', 'description' => 'Jo orders abhi pending ya ban rahe hain', 'prompt' => 'Mere chalu (open) orders dikhao.'],
        'owner:today_orders' => ['section' => 'Orders', 'title' => '🧾 Aaj ke orders', 'description' => 'Aaj aaye saare orders', 'prompt' => 'Aaj ke saare orders dikhao.'],
        'owner:sales_today' => ['section' => 'Reports', 'title' => '📊 Aaj ki sale', 'description' => 'Sale, orders, top items', 'prompt' => 'Aaj ki sales report do.', 'owner_only' => true],
        'owner:sales_week' => ['section' => 'Reports', 'title' => '📈 Is hafte ki report', 'description' => 'Monday se ab tak, pichhle hafte se tulna', 'prompt' => 'Is hafte ki sales report do.', 'owner_only' => true],
        'owner:sales_month' => ['section' => 'Reports', 'title' => '🗓️ Is mahine ki report', 'description' => 'Mahine ki sale, pichhle mahine se tulna', 'prompt' => 'Is mahine ki sales report do.', 'owner_only' => true],
        'owner:menu' => ['section' => 'Shop', 'title' => '🍽️ Mera menu', 'description' => 'Saare items aur unke daam', 'prompt' => 'Mera poora menu dikhao.'],
        'owner:add_item' => ['section' => 'Shop', 'title' => '➕ Naya item add karein', 'description' => 'Menu mein nayi dish jodiye', 'prompt' => 'Main menu mein naya item add karna chahta hoon. Mujhse zaroori details poochho.'],
        'owner:pause' => ['section' => 'Shop', 'title' => '⏸️ Orders band karein', 'description' => 'Thodi der ke liye naye orders rokiye', 'prompt' => 'Naye orders lena band karo.'],
        'owner:resume' => ['section' => 'Shop', 'title' => '▶️ Orders chalu karein', 'description' => 'Naye orders phir se lijiye', 'prompt' => 'Naye orders lena chalu karo.'],
        'owner:help' => ['section' => 'Shop', 'title' => '❓ Help', 'description' => 'AI assistant kya kya kar sakta hai', 'prompt' => 'Tum mere liye kya kya kar sakte ho? Short mein batao.'],
    ];

    public function isGreeting(?string $text): bool
    {
        $word = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', '', (string) $text)));

        return in_array($word, self::GREETINGS, true);
    }

    public function message(Vendor $vendor, VendorMember $member): InteractiveMessage
    {
        $sections = [];

        foreach ($this->rowsFor($vendor, $member) as $id => $row) {
            $sections[$row['section']][] = ['id' => $id, 'title' => $row['title'], 'description' => $row['description']];
        }

        $status = $vendor->is_accepting_orders ? '🟢 Orders chalu hain' : '🔴 Orders band hain';

        return InteractiveMessage::list(
            body: "Namaste {$member->name} 👋\n{$status}\n\nNeeche *Options* dabaiye aur chuniye, ya seedha likhiye jo karna hai.",
            buttonText: '📋 Options',
            sections: $sections,
            headerText: mb_substr($vendor->business_name, 0, 60),
            footer: "Shop code {$vendor->shop_code}",
        );
    }

    /**
     * The request behind a tapped row, matched by row ID or, when the ID did
     * not come through, by its title.
     */
    public function promptFor(?string $replyId, ?string $text): ?string
    {
        if ($replyId !== null && isset(self::ROWS[$replyId])) {
            return self::ROWS[$replyId]['prompt'];
        }

        foreach (self::ROWS as $row) {
            if ($text !== null && trim($text) === $row['title']) {
                return $row['prompt'];
            }
        }

        return null;
    }

    /**
     * @return array<string, array{section: string, title: string, description: string, prompt: string, owner_only?: bool}>
     */
    private function rowsFor(Vendor $vendor, VendorMember $member): array
    {
        $hidden = [$vendor->is_accepting_orders ? 'owner:resume' : 'owner:pause'];

        return array_filter(
            self::ROWS,
            fn (array $row, string $id): bool => ! in_array($id, $hidden, true)
                && (! ($row['owner_only'] ?? false) || $member->role === VendorMemberRole::Owner),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}

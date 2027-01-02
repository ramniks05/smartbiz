<?php

namespace App\Modules\Assistant\Services;

use App\Modules\Vendor\Enums\VendorMemberRole;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\WhatsApp\Data\InteractiveMessage;

/**
 * The tap-to-choose options list a shop member gets when they greet the
 * assistant. A row either stands for a request the assistant answers
 * (prompt) or for an action handled directly (stock list, shop link).
 */
class OwnerMenu
{
    public const STOCK = 'owner:stock';

    public const SHARE = 'owner:share';

    public const PENDING = 'owner:pending';

    /**
     * The quick reply button of the new order template.
     */
    private const PENDING_ORDERS_TEXT = 'orders dikhao';

    private const GREETINGS = ['hi', 'hii', 'hello', 'helo', 'hey', 'namaste', 'namaskar', 'help', 'options', 'option', 'start', 'shuru'];

    /**
     * @var array<string, array{section: string, title: string, description: string, prompt?: string, owner_only?: bool}>
     */
    private const ROWS = [
        'owner:open_orders' => ['section' => 'Orders', 'title' => '📋 Chalu orders', 'description' => 'Jo orders abhi pending ya ban rahe hain', 'prompt' => 'Mere chalu (open) orders dikhao.'],
        'owner:today_orders' => ['section' => 'Orders', 'title' => '🧾 Aaj ke orders', 'description' => 'Aaj aaye saare orders', 'prompt' => 'Aaj ke saare orders dikhao.'],
        'owner:sales_today' => ['section' => 'Reports', 'title' => '📊 Aaj ki sale', 'description' => 'Sale, orders, top items', 'prompt' => 'Aaj ki sales report do.', 'owner_only' => true],
        'owner:sales_week' => ['section' => 'Reports', 'title' => '📈 Is hafte ki report', 'description' => 'Monday se ab tak, pichhle hafte se tulna', 'prompt' => 'Is hafte ki sales report do.', 'owner_only' => true],
        'owner:sales_month' => ['section' => 'Reports', 'title' => '🗓️ Is mahine ki report', 'description' => 'Mahine ki sale, pichhle mahine se tulna', 'prompt' => 'Is mahine ki sales report do.', 'owner_only' => true],
        self::STOCK => ['section' => 'Shop', 'title' => '🍽️ Menu / Item khatam', 'description' => 'Items, daam aur khatam/wapas ek tap mein'],
        'owner:add_item' => ['section' => 'Shop', 'title' => '➕ Naya item add karein', 'description' => 'Catalogue mein naya item jodiye', 'prompt' => 'Main catalogue mein naya item add karna chahta hoon. Mujhse zaroori details poochho.'],
        'owner:pause' => ['section' => 'Shop', 'title' => '⏸️ Orders band karein', 'description' => 'Thodi der ke liye naye orders rokiye', 'prompt' => 'Naye orders lena band karo.'],
        'owner:resume' => ['section' => 'Shop', 'title' => '▶️ Orders chalu karein', 'description' => 'Naye orders phir se lijiye', 'prompt' => 'Naye orders lena chalu karo.'],
        self::SHARE => ['section' => 'Shop', 'title' => '🔗 Mera shop link', 'description' => 'Customers ko bhejne layak order link'],
        'owner:help' => ['section' => 'Shop', 'title' => '❓ Help', 'description' => 'AI assistant kya kya kar sakta hai', 'prompt' => 'Tum mere liye kya kya kar sakte ho? Short mein batao.'],
    ];

    public function isGreeting(?string $text): bool
    {
        $word = mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', '', (string) $text)));

        return in_array($word, self::GREETINGS, true);
    }

    public function message(Vendor $vendor, VendorMember $member): InteractiveMessage
    {
        $copy = app(ShopCopy::class)->forVendor($vendor);
        $sections = [];

        foreach ($this->rowsFor($vendor, $member) as $id => $row) {
            if ($id === self::STOCK) {
                $row['title'] = $copy['emoji'].' '.$copy['manage'].' / Item khatam';
            }

            if ($id === 'owner:add_item') {
                $row['description'] = $copy['manage'].' mein naya item jodiye';
            }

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
     * The tapped row's ID, matched by row ID or, when the ID did not come
     * through, by its title.
     */
    public function rowFor(?string $replyId, ?string $text): ?string
    {
        if (mb_strtolower(trim((string) $text)) === self::PENDING_ORDERS_TEXT) {
            return self::PENDING;
        }

        if ($replyId !== null && isset(self::ROWS[$replyId])) {
            return $replyId;
        }

        foreach (self::ROWS as $id => $row) {
            if ($text !== null && trim($text) === $row['title']) {
                return $id;
            }
        }

        if ($text !== null && str_contains(trim($text), 'Item khatam')) {
            return self::STOCK;
        }

        return null;
    }

    /**
     * The request behind a tapped row the assistant answers.
     */
    public function promptFor(?string $replyId, ?string $text, ?Vendor $vendor = null): ?string
    {
        $row = $this->rowFor($replyId, $text);

        if ($row === null) {
            return null;
        }

        if ($row === 'owner:add_item' && $vendor !== null) {
            $manage = app(ShopCopy::class)->forVendor($vendor)['manage_lower'];

            return "Main {$manage} mein naya item add karna chahta hoon. Mujhse zaroori details poochho.";
        }

        return self::ROWS[$row]['prompt'] ?? null;
    }

    /**
     * @return array<string, array{section: string, title: string, description: string, prompt?: string, owner_only?: bool}>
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

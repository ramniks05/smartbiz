<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Services\OwnerMenu;
use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Services\OrderButtons;
use App\Modules\Ordering\Services\OrderMessages;
use App\Modules\Ordering\Services\StorefrontLink;
use App\Modules\Shared\Support\Money;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\Vendor\Services\ShopProfile;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Handles the options a shop member taps that need no AI: the menu list
 * where a dish is switched between available and sold out with one tap,
 * and the shop's shareable order link.
 */
class HandleOwnerOption implements ShouldQueue
{
    use Queueable;

    public const TOGGLE_PREFIX = 'product:toggle:';

    /**
     * Followed by "{section id, 0 for no section, or all}:{page}".
     */
    public const SECTION_PREFIX = 'owner:stock:';

    private const ALL_ITEMS = 'all';

    private const MAX_LIST_ROWS = 10;

    private const ITEMS_PER_PAGE = 9;

    private const MAX_PENDING_ORDERS = 5;

    public int $tries = 1;

    public function __construct(public InboundEvent $event, public string $option) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, AuditLogger $auditLogger, OrderButtons $orderButtons, OrderMessages $orderMessages, StorefrontLink $storefrontLink, ShopCopy $shopCopy, ShopProfile $shopProfile): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $auditLogger, $orderButtons, $orderMessages, $storefrontLink, $shopCopy, $shopProfile): void {
            $member = VendorMember::query()->handlesOrders()->where('phone_number', $event->sender_phone_number)->first();

            if ($member === null) {
                return;
            }

            if ($this->option === OwnerMenu::SHARE) {
                $this->sendShopLink($vendor, $messenger, $storefrontLink, $shopCopy, $shopProfile);

                return;
            }

            if ($this->option === OwnerMenu::PENDING) {
                $this->sendPendingOrders($vendor, $messenger, $orderButtons, $orderMessages);

                return;
            }

            if (str_starts_with($this->option, self::TOGGLE_PREFIX)) {
                [$notice, $product] = $this->toggleProduct((int) Str::after($this->option, self::TOGGLE_PREFIX), $vendor, $member, $auditLogger);
                $this->sendStockItems($vendor, $messenger, $shopCopy, $product === null ? self::ALL_ITEMS : $this->sectionKeyFor($product), 1, $notice);
            } elseif (str_starts_with($this->option, self::SECTION_PREFIX)) {
                [$sectionKey, $page] = array_pad(explode(':', Str::after($this->option, self::SECTION_PREFIX)), 2, '1');
                $this->sendStockItems($vendor, $messenger, $shopCopy, $sectionKey, max(1, (int) $page));
            } else {
                $this->sendStockOverview($vendor, $messenger, $shopCopy);
            }
        });
    }

    /**
     * @return array{0: string, 1: Product|null}
     */
    private function toggleProduct(int $productId, Vendor $vendor, VendorMember $member, AuditLogger $auditLogger): array
    {
        $product = Product::query()->whereIn('status', [ProductStatus::Active, ProductStatus::Draft])->find($productId);

        $manage = app(ShopCopy::class)->forVendor($vendor)['manage_lower'];

        if ($product === null) {
            return ["⚠️ Yeh item ab {$manage} mein nahi hai.", null];
        }

        $previousStatus = $product->status;
        $product->update(['status' => $previousStatus === ProductStatus::Active ? ProductStatus::Draft : ProductStatus::Active]);

        $auditLogger->record('product.status_updated', $product, [
            'from' => $previousStatus->value,
            'to' => $product->status->value,
            'via' => 'whatsapp_options',
        ], $member, $product->vendor_id);

        return [
            $product->status === ProductStatus::Active
                ? "🟢 *{$product->name}* wapas {$manage} par aa gaya."
                : "🔴 *{$product->name}* khatam mark ho gaya, customers ko nahi dikhega.",
            $product,
        ];
    }

    /**
     * A small menu is listed dish by dish; a bigger one section by section,
     * since a WhatsApp list holds at most ten rows.
     */
    private function sendStockOverview(Vendor $vendor, VendorMessenger $messenger, ShopCopy $shopCopy): void
    {
        $copy = $shopCopy->forVendor($vendor);
        $products = $this->stockQuery()->with('category:id,name')->inMenuOrder()->get(['id', 'catalog_category_id', 'status']);

        if ($products->isEmpty()) {
            $messenger->sendText($vendor, $this->event->sender_phone_number, "{$copy['manage']} mein abhi koi item nahi hai.\nAdd karne ke liye likhiye, jaise: *{$copy['add_example']}*", $this->event);

            return;
        }

        if ($products->count() <= self::MAX_LIST_ROWS) {
            $this->sendStockItems($vendor, $messenger, $shopCopy, self::ALL_ITEMS, 1);

            return;
        }

        $rows = $products->groupBy(fn (Product $product): int => $product->catalog_category_id ?? 0)
            ->take(self::MAX_LIST_ROWS)
            ->map(fn (Collection $sectionProducts, int $sectionId): array => [
                'id' => self::SECTION_PREFIX.$sectionId.':1',
                'title' => Str::limit($sectionProducts->first()->category?->name ?? 'Aur items', 21),
                'description' => $sectionProducts->count().' items'.($this->soldOutCount($sectionProducts) > 0 ? ' · '.$this->soldOutCount($sectionProducts).' khatam' : ''),
            ])
            ->values()
            ->all();

        $messenger->sendInteractive($vendor, $this->event->sender_phone_number, InteractiveMessage::list(
            body: "{$copy['emoji']} *Aapka {$copy['manage_lower']}* ({$products->count()} items, {$this->soldOutCount($products)} khatam)\nSection chuniye, phir item par tap karke use khatam ya wapas kijiye.",
            buttonText: '📂 Sections',
            sections: [$copy['manage'].' sections' => $rows],
        ), $this->event);
    }

    private function sendStockItems(Vendor $vendor, VendorMessenger $messenger, ShopCopy $shopCopy, string $sectionKey, int $page, ?string $notice = null): void
    {
        $copy = $shopCopy->forVendor($vendor);
        $products = $this->stockQuery()
            ->with('category:id,name')
            ->when($sectionKey === '0', fn ($query) => $query->whereNull('catalog_category_id'))
            ->when($sectionKey !== '0' && $sectionKey !== self::ALL_ITEMS, fn ($query) => $query->where('catalog_category_id', (int) $sectionKey))
            ->inMenuOrder()
            ->get();

        if ($products->isEmpty()) {
            $this->sendStockOverview($vendor, $messenger, $shopCopy);

            return;
        }

        $pageCount = (int) ceil($products->count() / self::ITEMS_PER_PAGE);
        $page = min($page, $pageCount);

        $rows = $products->forPage($page, self::ITEMS_PER_PAGE)->map(fn (Product $product): array => [
            'id' => self::TOGGLE_PREFIX.$product->id,
            'title' => Str::limit($product->name, 21),
            'description' => ($product->status === ProductStatus::Active ? '🟢 '.$copy['manage'].' par' : '🔴 Khatam').' · '.Money::format($product->price_paise).' · tap karke '.($product->status === ProductStatus::Active ? 'khatam karein' : 'wapas laayein'),
        ])->values()->all();

        if ($page < $pageCount) {
            $rows[] = ['id' => self::SECTION_PREFIX.$sectionKey.':'.($page + 1), 'title' => '➡️ Aur items', 'description' => 'Page '.($page + 1).' / '.$pageCount];
        }

        $title = $sectionKey === self::ALL_ITEMS ? 'Aapka '.$copy['manage_lower'] : ($products->first()->category?->name ?? 'Aur items');
        $pageLabel = $pageCount > 1 ? " · page {$page}/{$pageCount}" : '';

        $messenger->sendInteractive($vendor, $this->event->sender_phone_number, InteractiveMessage::list(
            body: trim(($notice ?? '')."\n\n{$copy['emoji']} *{$title}* ({$products->count()} items, {$this->soldOutCount($products)} khatam{$pageLabel})\nItem chuniye: 🟢 wala khatam hoga, 🔴 wala wapas aayega."),
            buttonText: $copy['emoji'].' Items',
            sections: [Str::limit($title, 20) => $rows],
        ), $this->event);
    }

    /**
     * @return Builder<Product>
     */
    private function stockQuery(): Builder
    {
        return Product::query()->whereIn('status', [ProductStatus::Active, ProductStatus::Draft]);
    }

    /**
     * After a tap the owner returns to the list the dish was picked from.
     */
    private function sectionKeyFor(Product $product): string
    {
        return $this->stockQuery()->count() <= self::MAX_LIST_ROWS ? self::ALL_ITEMS : (string) ($product->catalog_category_id ?? 0);
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function soldOutCount(Collection $products): int
    {
        return $products->where('status', ProductStatus::Draft)->count();
    }

    /**
     * Orders still waiting for Accept / Reject, oldest first, each with its buttons.
     */
    private function sendPendingOrders(Vendor $vendor, VendorMessenger $messenger, OrderButtons $orderButtons, OrderMessages $orderMessages): void
    {
        $orders = Order::query()
            ->with('items')
            ->where('status', OrderStatus::Placed)
            ->oldest('placed_at')
            ->limit(self::MAX_PENDING_ORDERS)
            ->get();

        if ($orders->isEmpty()) {
            $messenger->sendText($vendor, $this->event->sender_phone_number, "✅ Koi naya order pending nahi hai.\nChalu orders dekhne ke liye *hi* bhejiye aur Options se chuniye.", $this->event);

            return;
        }

        foreach ($orders as $order) {
            $alert = $orderButtons->forOwner($order, $orderMessages->placedForOwner($order));

            if ($alert !== null) {
                $messenger->sendInteractive($vendor, $this->event->sender_phone_number, $alert, $this->event, $order->id);
            }
        }
    }

    private function sendShopLink(Vendor $vendor, VendorMessenger $messenger, StorefrontLink $storefrontLink, ShopCopy $shopCopy, ShopProfile $shopProfile): void
    {
        $copy = $shopCopy->forVendor($vendor);
        $centralNumber = preg_replace('/\D/', '', (string) config('smartbiz.whatsapp.central_display_number'));
        $orderText = "{$vendor->shop_code} {$copy['catalog_lower']}";

        $messenger->sendText($vendor, $this->event->sender_phone_number, "🔗 Neeche wala message customers ko forward kijiye, ya WhatsApp status aur groups mein daaliye. Customer tap karke seedha aapka {$copy['catalog_lower']} khol payenge.\nFacebook ya Instagram link save karne ke liye likhiye, jaise: *instagram meeraboutique*. Product share karna ho to naam ke saath *share* likhiye.", $this->event);

        $messenger->sendText($vendor, $this->event->sender_phone_number, implode("\n", array_filter([
            "{$copy['emoji']} *{$vendor->business_name}* se ab WhatsApp par order kijiye!",
            '',
            "👉 {$copy['catalog']} dekhne aur order karne ke liye tap kijiye: ".$storefrontLink->publicMenu($vendor),
            $centralNumber !== '' ? 'WhatsApp se order karna ho to: https://wa.me/'.$centralNumber.'?text='.rawurlencode($orderText) : null,
            $centralNumber !== '' ? "Ya +{$centralNumber} par *{$orderText}* likhkar bhejiye." : "Hamare WhatsApp number par *{$orderText}* likhkar bhejiye.",
            '💵 Cash on Delivery',
            ...$shopProfile->shareLines($vendor),
        ], fn (?string $line): bool => $line !== null)), $this->event);
    }
}

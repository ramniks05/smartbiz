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
use App\Modules\Shared\Support\Money;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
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

    private const MAX_LIST_ROWS = 10;

    private const MAX_PENDING_ORDERS = 5;

    public int $tries = 1;

    public function __construct(public InboundEvent $event, public string $option) {}

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, AuditLogger $auditLogger, OrderButtons $orderButtons, OrderMessages $orderMessages): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $auditLogger, $orderButtons, $orderMessages): void {
            $member = VendorMember::query()->handlesOrders()->where('phone_number', $event->sender_phone_number)->first();

            if ($member === null) {
                return;
            }

            if ($this->option === OwnerMenu::SHARE) {
                $this->sendShopLink($vendor, $messenger);

                return;
            }

            if ($this->option === OwnerMenu::PENDING) {
                $this->sendPendingOrders($vendor, $messenger, $orderButtons, $orderMessages);

                return;
            }

            $notice = str_starts_with($this->option, self::TOGGLE_PREFIX)
                ? $this->toggleProduct((int) Str::after($this->option, self::TOGGLE_PREFIX), $member, $auditLogger)
                : null;

            $this->sendStockList($vendor, $messenger, $notice);
        });
    }

    private function toggleProduct(int $productId, VendorMember $member, AuditLogger $auditLogger): ?string
    {
        $product = Product::query()->whereIn('status', [ProductStatus::Active, ProductStatus::Draft])->find($productId);

        if ($product === null) {
            return '⚠️ Yeh item ab menu mein nahi hai.';
        }

        $previousStatus = $product->status;
        $product->update(['status' => $previousStatus === ProductStatus::Active ? ProductStatus::Draft : ProductStatus::Active]);

        $auditLogger->record('product.status_updated', $product, [
            'from' => $previousStatus->value,
            'to' => $product->status->value,
            'via' => 'whatsapp_options',
        ], $member, $product->vendor_id);

        return $product->status === ProductStatus::Active
            ? "🟢 *{$product->name}* wapas menu par aa gaya."
            : "🔴 *{$product->name}* khatam mark ho gaya, customers ko nahi dikhega.";
    }

    private function sendStockList(Vendor $vendor, VendorMessenger $messenger, ?string $notice): void
    {
        $products = Product::query()
            ->whereIn('status', [ProductStatus::Active, ProductStatus::Draft])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ProductStatus::Active->value])
            ->orderBy('name')
            ->get();

        if ($products->isEmpty()) {
            $messenger->sendText($vendor, $this->event->sender_phone_number, "Menu mein abhi koi item nahi hai.\nAdd karne ke liye likhiye, jaise: *Paneer Tikka 180 rupaye veg add karo*", $this->event);

            return;
        }

        $rows = $products->take(self::MAX_LIST_ROWS)->map(fn (Product $product): array => [
            'id' => self::TOGGLE_PREFIX.$product->id,
            'title' => Str::limit($product->name, 21),
            'description' => ($product->status === ProductStatus::Active ? '🟢 Menu par' : '🔴 Khatam').' · '.Money::format($product->price_paise).' · tap karke '.($product->status === ProductStatus::Active ? 'khatam karein' : 'wapas laayein'),
        ])->values()->all();

        $more = $products->count() > self::MAX_LIST_ROWS
            ? "\n\nPehle ".self::MAX_LIST_ROWS.' items dikh rahe hain. Baaki ke liye likhiye, jaise: *Paneer Tikka khatam*'
            : '';

        $messenger->sendInteractive($vendor, $this->event->sender_phone_number, InteractiveMessage::list(
            body: trim(($notice ?? '')."\n\n🍽️ *Aapka menu* ({$products->where('status', ProductStatus::Active)->count()} items on)\nItem chuniye: 🟢 wala khatam hoga, 🔴 wala wapas aayega.{$more}"),
            buttonText: '🍽️ Items',
            sections: ['Menu' => $rows],
        ), $this->event);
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
                $messenger->sendInteractive($vendor, $this->event->sender_phone_number, $alert, $this->event);
            }
        }
    }

    private function sendShopLink(Vendor $vendor, VendorMessenger $messenger): void
    {
        $centralNumber = preg_replace('/\D/', '', (string) config('smartbiz.whatsapp.central_display_number'));
        $orderText = "{$vendor->shop_code} menu";

        $messenger->sendText($vendor, $this->event->sender_phone_number, '🔗 Neeche wala message customers ko forward kijiye, ya WhatsApp status aur groups mein daaliye. Customer tap karke seedha aapka menu khol payenge.', $this->event);

        $messenger->sendText($vendor, $this->event->sender_phone_number, implode("\n", array_filter([
            "🍽️ *{$vendor->business_name}* se ab WhatsApp par order kijiye!",
            '',
            $centralNumber !== '' ? '👉 Menu dekhne aur order karne ke liye tap kijiye: https://wa.me/'.$centralNumber.'?text='.rawurlencode($orderText) : null,
            $centralNumber !== '' ? "Ya +{$centralNumber} par *{$orderText}* likhkar bhejiye." : "Hamare WhatsApp number par *{$orderText}* likhkar bhejiye.",
            '💵 Cash on Delivery',
        ], fn (?string $line): bool => $line !== null)), $this->event);
    }
}

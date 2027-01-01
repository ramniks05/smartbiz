<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Services\DishPhotoLookup;
use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Actions\StoreProductImage;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\DishPhotoRequest;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * Saves a photo a shop member sent onto one dish, including dishes already
 * on the menu. A later photo of the same dish replaces the old one.
 */
class AttachDishPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public InboundEvent $event) {}

    public static function isImage(InboundEvent $event): bool
    {
        return ($event->media['type'] ?? null) === 'image' && filled($event->media['link'] ?? null);
    }

    /**
     * A photo is a dish photo when the member already named the dish, or the
     * caption is that dish's name. A plain menu photo stays with the menu reader.
     */
    public static function shouldAttach(InboundEvent $event, DishPhotoRequest $requests, DishPhotoLookup $lookup): bool
    {
        if (! self::isImage($event) || $event->vendor === null || $event->sender_phone_number === null) {
            return false;
        }

        if ($requests->pendingProductId($event->vendor->id, $event->sender_phone_number) !== null) {
            return true;
        }

        $caption = $event->body ?: ($event->media['caption'] ?? null);

        if (! is_string($caption) || trim($caption) === '') {
            return false;
        }

        if ($requests->dishNameFromText($caption) !== null) {
            return true;
        }

        return $lookup->matches($event->vendor, $caption)->count() === 1
            && mb_strtolower($lookup->matches($event->vendor, $caption)->first()->name) === mb_strtolower(trim($caption));
    }

    public function handle(
        TenantContext $tenantContext,
        VendorMessenger $messenger,
        DishPhotoRequest $requests,
        DishPhotoLookup $lookup,
        StoreProductImage $storeProductImage,
        AuditLogger $auditLogger,
    ): void {
        $event = $this->event;
        $vendor = $event->vendor;
        $phoneNumber = $event->sender_phone_number;

        if ($vendor === null || $phoneNumber === null || ! self::isImage($event)) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $phoneNumber, $messenger, $requests, $lookup, $storeProductImage, $auditLogger): void {
            $member = VendorMember::query()->handlesOrders()->where('phone_number', $phoneNumber)->first();

            if ($member === null) {
                return;
            }

            $product = $this->productFor($event, $vendor->id, $phoneNumber, $requests, $lookup);

            if ($product === null) {
                $messenger->sendText($vendor, $phoneNumber, "Yeh photo kis dish ki hai?\nPehle naam likhiye, jaise *Paneer Tikka ki photo*, ya photo ke caption mein dish ka naam likhiye.", $event);

                return;
            }

            try {
                $bytes = $this->download($event);
                $hadPhoto = filled($product->image_path);
                $storeProductImage->handle($product, $bytes);
            } catch (InvalidArgumentException $exception) {
                $messenger->sendText($vendor, $phoneNumber, '⚠️ '.$exception->getMessage(), $event);

                return;
            } catch (Throwable $exception) {
                report($exception);
                $messenger->sendText($vendor, $phoneNumber, 'Photo save nahi ho payi. Thodi der baad dobara bhejiye.', $event);

                return;
            }

            $requests->forget($vendor->id, $phoneNumber);

            $auditLogger->record('product.image_updated', $product, [
                'replaced' => $hadPhoto,
                'via' => 'whatsapp',
            ], $member, $vendor->id);

            $done = $hadPhoto ? 'photo update ho gayi' : 'photo lag gayi';
            $messenger->sendText($vendor, $phoneNumber, "✅ *{$product->name}* ki {$done}. Customer ko order page par yeh photo dikhegi.", $event);
        });
    }

    private function productFor(InboundEvent $event, int $vendorId, string $phoneNumber, DishPhotoRequest $requests, DishPhotoLookup $lookup): ?Product
    {
        $caption = $event->body ?: ($event->media['caption'] ?? null);
        $dishName = $requests->dishNameFromCaption(is_string($caption) ? $caption : null);

        if ($dishName !== null) {
            $matches = $lookup->matches($event->vendor, $dishName);

            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        $pendingId = $requests->pendingProductId($vendorId, $phoneNumber);

        if ($pendingId === null) {
            return null;
        }

        return Product::query()->where('vendor_id', $vendorId)->find($pendingId);
    }

    private function download(InboundEvent $event): string
    {
        try {
            $response = Http::timeout(30)->get($event->media['link']);
        } catch (ConnectionException $exception) {
            report($exception);

            throw new InvalidArgumentException('Photo download nahi ho payi. Dobara bhejiye.');
        }

        if ($response->failed() || $response->body() === '') {
            throw new InvalidArgumentException('Photo download nahi ho payi. Dobara bhejiye.');
        }

        return $response->body();
    }
}

<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Agents\MenuReader;
use App\Modules\Assistant\Services\MenuPhotoDraft;
use App\Modules\BusinessTemplate\Data\TemplateField;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\Vendor\Services\ShopCopy;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\VendorMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Base64Image;
use Throwable;

/**
 * Reads a menu photo (or PDF) a shop member sends and shows what was found
 * with Add / Drop buttons. Nothing is saved until the member confirms.
 */
class ReadMenuPhoto implements ShouldQueue
{
    use Queueable;

    public const FAILED_REPLY = 'Maaf kijiye, photo abhi padh nahi paaya. Thodi der baad dobara bhejiye, ya dishes price ke saath likh kar bhejiye.';

    private const MAX_FILE_BYTES = 10 * 1024 * 1024;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public InboundEvent $event) {}

    /**
     * Whether the message carries a file the menu reader can open.
     */
    public static function canRead(InboundEvent $event): bool
    {
        return in_array($event->media['type'] ?? null, ['image', 'document'], true)
            && filled($event->media['link'] ?? null)
            && ($event->media['type'] === 'image' || str_contains((string) ($event->media['mime_type'] ?? ''), 'pdf'));
    }

    public function handle(TenantContext $tenantContext, VendorMessenger $messenger, MenuPhotoDraft $drafts): void
    {
        $event = $this->event;
        $vendor = $event->vendor;

        if ($vendor === null || $event->sender_phone_number === null || ! self::canRead($event)) {
            return;
        }

        $tenantContext->run($vendor, function () use ($event, $vendor, $messenger, $drafts): void {
            if (! VendorMember::query()->handlesOrders()->where('phone_number', $event->sender_phone_number)->exists()) {
                return;
            }

            $copy = app(ShopCopy::class)->forVendor($vendor);
            $messenger->sendText($vendor, $event->sender_phone_number, "⏳ {$copy['manage']} padh raha hoon, ek minute dijiye…", $event);

            $reader = MenuReader::make(vendor: $vendor);
            $menu = $this->readMenu($reader);

            if ($menu === null) {
                $messenger->sendText($vendor, $event->sender_phone_number, self::FAILED_REPLY, $event);

                return;
            }

            $sections = $drafts->sectionsFrom($menu, array_map(fn (TemplateField $field): string => $field->key, $reader->requiredFields()), $copy['manage']);

            if (($menu['is_menu'] ?? false) !== true || $sections === []) {
                $messenger->sendText($vendor, $event->sender_phone_number, "Is photo mein item aur price nahi mile. 🙏\n{$copy['manage']} ki saaf, seedhi aur poori photo bhejiye jisme naam aur price dono padhe ja sakein.", $event);

                return;
            }

            $this->sendDraft($vendor, $messenger, $drafts->messages($drafts->add($vendor->id, $event->sender_phone_number, $sections), $copy));
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readMenu(MenuReader $reader): ?array
    {
        try {
            $response = Http::timeout(30)->get($this->event->media['link']);
        } catch (ConnectionException $exception) {
            report($exception);

            return null;
        }

        if ($response->failed() || $response->body() === '' || strlen($response->body()) > self::MAX_FILE_BYTES) {
            return null;
        }

        $mimeType = strtok((string) ($this->event->media['mime_type'] ?? $response->header('Content-Type')), ';') ?: 'image/jpeg';
        $file = str_contains($mimeType, 'pdf')
            ? new Base64Document(base64_encode($response->body()), 'application/pdf')
            : new Base64Image(base64_encode($response->body()), $mimeType);

        try {
            $copy = app(ShopCopy::class)->forVendor($this->event->vendor);
            $prompt = $copy['is_kitchen'] ? 'Read every dish on this menu.' : 'Read every item on this catalogue.';

            return $reader->prompt($prompt, attachments: [$file])->toArray();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @param  array{preview: ?string, buttons: InteractiveMessage}  $messages
     */
    private function sendDraft(Vendor $vendor, VendorMessenger $messenger, array $messages): void
    {
        if ($messages['preview'] !== null) {
            $messenger->sendText($vendor, $this->event->sender_phone_number, $messages['preview'], $this->event);
        }

        $messenger->sendInteractive($vendor, $this->event->sender_phone_number, $messages['buttons'], $this->event);
    }
}

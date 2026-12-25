<?php

namespace App\Modules\WhatsApp\Services;

use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\WhatsApp\Contracts\WhatsAppSender;
use App\Modules\WhatsApp\Data\InteractiveMessage;
use App\Modules\WhatsApp\Data\PortalCredentials;
use App\Modules\WhatsApp\Data\TemplateMessage;
use App\Modules\WhatsApp\Enums\InboundEventType;
use App\Modules\WhatsApp\Exceptions\PortalNotConfiguredException;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use App\Modules\WhatsApp\Portal\PortalCredentialsResolver;
use Closure;
use Illuminate\Support\Str;

/**
 * Sends a WhatsApp message on behalf of a shop through its active channel and
 * records it, so it shows up in conversation history and delivery tracking.
 * A failed send is recorded as failed and reported, never thrown.
 */
class VendorMessenger
{
    private const WINDOW_MARGIN_MINUTES = 10;

    public function __construct(
        private TenantContext $tenantContext,
        private PortalCredentialsResolver $credentialsResolver,
        private WhatsAppSender $sender,
    ) {}

    public function sendText(Vendor $vendor, string $toPhoneNumber, string $body, ?InboundEvent $inResponseTo = null, ?int $orderId = null): ?OutboundMessage
    {
        return $this->send($vendor, $toPhoneNumber, $body, $inResponseTo, $orderId,
            fn (PortalCredentials $credentials): array => $this->sender->sendText($credentials, $toPhoneNumber, $body));
    }

    public function sendInteractive(Vendor $vendor, string $toPhoneNumber, InteractiveMessage $message, ?InboundEvent $inResponseTo = null, ?int $orderId = null): ?OutboundMessage
    {
        return $this->send($vendor, $toPhoneNumber, $message->body, $inResponseTo, $orderId,
            fn (PortalCredentials $credentials): array => $this->sender->sendInteractive($credentials, $toPhoneNumber, $message));
    }

    /**
     * Sends the interactive message when the recipient wrote to the shop in
     * the last 24 hours (WhatsApp delivers nothing else), otherwise the
     * approved template, when there is one.
     */
    public function sendInteractiveOrTemplate(Vendor $vendor, string $toPhoneNumber, InteractiveMessage $message, ?TemplateMessage $template, ?int $orderId = null): ?OutboundMessage
    {
        if ($template === null || $this->wroteRecently($vendor, $toPhoneNumber)) {
            return $this->sendInteractive($vendor, $toPhoneNumber, $message, orderId: $orderId);
        }

        return $this->send($vendor, $toPhoneNumber, "[template {$template->name}] {$message->body}", null, $orderId,
            fn (PortalCredentials $credentials): array => $this->sender->sendTemplate($credentials, $toPhoneNumber, $template));
    }

    /**
     * Allows a few minutes' margin so a send started just inside the window is not refused.
     */
    private function wroteRecently(Vendor $vendor, string $phoneNumber): bool
    {
        return InboundEvent::query()
            ->where('vendor_id', $vendor->id)
            ->where('sender_phone_number', $phoneNumber)
            ->where('event_type', InboundEventType::Message)
            ->where('created_at', '>=', now()->subDay()->addMinutes(self::WINDOW_MARGIN_MINUTES))
            ->exists();
    }

    /**
     * @param  Closure(PortalCredentials): array<string, mixed>  $deliver
     */
    private function send(Vendor $vendor, string $toPhoneNumber, string $body, ?InboundEvent $inResponseTo, ?int $orderId, Closure $deliver): ?OutboundMessage
    {
        return $this->tenantContext->run($vendor, function () use ($vendor, $toPhoneNumber, $body, $inResponseTo, $orderId, $deliver): ?OutboundMessage {
            $channel = $this->channelFor($inResponseTo?->channel_type);

            if ($channel === null) {
                return null;
            }

            $outboundMessage = OutboundMessage::create([
                'vendor_id' => $vendor->id,
                'inbound_event_id' => $inResponseTo?->id,
                'order_id' => $orderId,
                'recipient_phone_number' => $toPhoneNumber,
                'body' => $body,
                'delivery_status' => 'pending',
            ]);

            try {
                $response = $deliver($this->credentialsResolver->forChannel($channel));

                $outboundMessage->update([
                    'whatsapp_message_id' => data_get($response, 'data.wamid'),
                    'delivery_status' => data_get($response, 'data.status', 'accepted'),
                ]);
            } catch (PortalRequestFailedException|PortalNotConfiguredException $exception) {
                $outboundMessage->update([
                    'delivery_status' => 'failed',
                    'failed_reason' => Str::limit($exception->getMessage(), 250),
                ]);

                report($exception);
            }

            return $outboundMessage;
        });
    }

    /**
     * Replies go out on the channel the message came in on; otherwise a
     * shop's own number is preferred over the shared central number.
     */
    private function channelFor(?ChannelType $channelType): ?VendorChannel
    {
        return VendorChannel::query()
            ->where('is_active', true)
            ->when($channelType !== null, fn ($query) => $query->where('type', $channelType))
            ->orderByRaw('CASE WHEN type = ? THEN 0 ELSE 1 END', [ChannelType::Dedicated->value])
            ->first();
    }
}

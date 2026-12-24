<?php

namespace App\Modules\Assistant\Jobs;

use App\Modules\Assistant\Agents\OwnerAssistant;
use App\Modules\Assistant\Services\ConversationHistory;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Vendor\Models\VendorChannel;
use App\Modules\Vendor\Models\VendorMember;
use App\Modules\WhatsApp\Contracts\WhatsAppSender;
use App\Modules\WhatsApp\Exceptions\PortalNotConfiguredException;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Models\OutboundMessage;
use App\Modules\WhatsApp\Portal\PortalCredentialsResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Throwable;

/**
 * Answers a shop member's WhatsApp message with the owner assistant. Runs
 * once only: retrying after the send could deliver the reply twice.
 */
class ReplyToMember implements ShouldQueue
{
    use Queueable;

    public const FALLBACK_REPLY = 'Maaf kijiye, abhi jawab dene mein dikkat aa rahi hai. Thodi der baad dobara try karein.';

    private const MAX_REPLY_LENGTH = 4000;

    private const AI_ATTEMPTS = 2;

    public int $tries = 1;

    /**
     * @param  string|null  $prompt  What to ask the assistant instead of the message text, e.g. for a tapped option.
     */
    public function __construct(public InboundEvent $event, public ?string $prompt = null) {}

    public function handle(
        TenantContext $tenantContext,
        ConversationHistory $conversationHistory,
        PortalCredentialsResolver $credentialsResolver,
        WhatsAppSender $sender,
    ): void {
        $event = $this->event;

        if ($event->vendor === null || ($this->prompt ?? $event->body) === null || $event->sender_phone_number === null) {
            return;
        }

        $tenantContext->run($event->vendor, function () use ($event, $conversationHistory, $credentialsResolver, $sender): void {
            $member = VendorMember::query()
                ->where('phone_number', $event->sender_phone_number)
                ->where('is_active', true)
                ->whereNotNull('verified_at')
                ->first();

            $channel = VendorChannel::query()
                ->where('type', $event->channel_type)
                ->where('is_active', true)
                ->first();

            if ($member === null || $channel === null) {
                return;
            }

            $reply = $this->generateReply($event, $member, $conversationHistory);

            $outboundMessage = OutboundMessage::create([
                'vendor_id' => $event->vendor_id,
                'inbound_event_id' => $event->id,
                'recipient_phone_number' => $event->sender_phone_number,
                'body' => $reply,
                'delivery_status' => 'pending',
            ]);

            try {
                $response = $sender->sendText($credentialsResolver->forChannel($channel), $event->sender_phone_number, $reply);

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
        });
    }

    private function generateReply(InboundEvent $event, VendorMember $member, ConversationHistory $conversationHistory): string
    {
        $assistant = OwnerAssistant::make(
            vendor: $event->vendor,
            member: $member,
            history: $conversationHistory->forPhone($event->vendor_id, $event->sender_phone_number, $event),
        );

        try {
            // Some hosts' connections to the AI provider intermittently stall; a fresh attempt usually succeeds at once.
            $reply = retry(
                self::AI_ATTEMPTS,
                fn (): string => $assistant->prompt($this->prompt ?? $event->body)->text,
                when: fn (Throwable $exception): bool => $exception instanceof ProviderConnectionException,
            );
        } catch (Throwable $exception) {
            report($exception);

            return self::FALLBACK_REPLY;
        }

        $reply = trim($this->toWhatsAppFormatting($reply));

        return $reply === '' ? self::FALLBACK_REPLY : Str::limit($reply, self::MAX_REPLY_LENGTH);
    }

    /**
     * WhatsApp renders *bold*, not Markdown's **bold**.
     */
    private function toWhatsAppFormatting(string $text): string
    {
        return preg_replace('/\*\*(.+?)\*\*/s', '*$1*', $text);
    }
}

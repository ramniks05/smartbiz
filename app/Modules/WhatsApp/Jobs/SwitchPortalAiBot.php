<?php

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\WhatsApp\Contracts\WhatsAppSender;
use App\Modules\WhatsApp\Exceptions\PortalNotConfiguredException;
use App\Modules\WhatsApp\Exceptions\PortalRequestFailedException;
use App\Modules\WhatsApp\Portal\PortalContactBots;
use App\Modules\WhatsApp\Portal\PortalCredentialsResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pauses the central account's AI bot for a sender while a shop talks to
 * them, and resumes it when they come back, optionally greeting them. A
 * portal failure is reported but never stops the shop's own replies.
 */
class SwitchPortalAiBot implements ShouldQueue
{
    use Queueable;

    public const WELCOME_BACK = "👋 Welcome back to *Digital Creatorss*!\nType *SERVICES* to see what we offer, or ask us anything.";

    public int $tries = 1;

    public function __construct(
        public string $phoneNumber,
        public bool $enabled,
        public ?string $greeting = null,
    ) {}

    public function handle(PortalContactBots $contactBots, PortalCredentialsResolver $credentialsResolver, WhatsAppSender $sender): void
    {
        try {
            $credentials = $credentialsResolver->central();

            $contactBots->setAiBot($credentials, $this->phoneNumber, $this->enabled);

            if ($this->greeting !== null) {
                $sender->sendText($credentials, $this->phoneNumber, $this->greeting);
            }
        } catch (PortalRequestFailedException|PortalNotConfiguredException $exception) {
            report($exception);
        }
    }
}

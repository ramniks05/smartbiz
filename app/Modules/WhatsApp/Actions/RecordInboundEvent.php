<?php

namespace App\Modules\WhatsApp\Actions;

use App\Modules\WhatsApp\Jobs\ProcessInboundEvent;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Portal\PortalWebhookParser;

/**
 * Stores a webhook delivery and queues it for routing. A message the portal
 * delivers twice is stored and processed only once.
 */
class RecordInboundEvent
{
    public function __construct(private PortalWebhookParser $parser) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): ?InboundEvent
    {
        $attributes = $this->parser->parse($payload);

        if ($attributes === null) {
            return null;
        }

        $event = $attributes['message_dedupe_key'] !== null
            ? InboundEvent::createOrFirst(['message_dedupe_key' => $attributes['message_dedupe_key']], $attributes)
            : InboundEvent::create($attributes);

        if ($event->wasRecentlyCreated) {
            ProcessInboundEvent::dispatch($event);
        }

        return $event;
    }
}

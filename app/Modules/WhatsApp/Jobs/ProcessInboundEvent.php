<?php

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\Assistant\Jobs\ReplyToMember;
use App\Modules\Ordering\Jobs\WelcomeCustomer;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;
use App\Modules\WhatsApp\Models\InboundEvent;
use App\Modules\WhatsApp\Services\InboundMessageRouter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessInboundEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 30];

    public function __construct(public InboundEvent $event) {}

    public function handle(InboundMessageRouter $router): void
    {
        if ($this->event->processed_at !== null) {
            return;
        }

        $route = $router->route($this->event);

        $this->event->update([
            'routing_outcome' => $route->outcome,
            'channel_type' => $route->channel,
            'sender_role' => $route->senderRole,
            'vendor_id' => $route->vendor?->id,
            'processed_at' => now(),
        ]);

        if ($route->outcome !== RoutingOutcome::Routed) {
            return;
        }

        if ($route->senderRole === SenderRole::Member && $this->event->body !== null) {
            ReplyToMember::dispatch($this->event);
        }

        if ($route->senderRole === SenderRole::Customer) {
            WelcomeCustomer::dispatch($this->event);
        }
    }
}

<?php

namespace App\Modules\WhatsApp\Data;

use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;
use App\Modules\WhatsApp\Enums\RoutingOutcome;
use App\Modules\WhatsApp\Enums\SenderRole;

final readonly class InboundRoute
{
    public function __construct(
        public RoutingOutcome $outcome,
        public ?ChannelType $channel = null,
        public ?SenderRole $senderRole = null,
        public ?Vendor $vendor = null,
    ) {}
}

<?php

namespace App\Modules\Vendor\Data;

use App\Modules\Vendor\Enums\ChannelType;
use App\Modules\Vendor\Models\Vendor;

final readonly class InboundVendorResolution
{
    public function __construct(
        public ChannelType $channel,
        public ?Vendor $vendor,
    ) {}

    /**
     * The message arrived on the central number without a recognizable shop code,
     * so the customer must be asked to choose a shop.
     */
    public function requiresShopSelection(): bool
    {
        return $this->vendor === null;
    }
}

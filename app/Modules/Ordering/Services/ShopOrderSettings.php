<?php

namespace App\Modules\Ordering\Services;

use App\Modules\Ordering\Enums\Fulfilment;
use App\Modules\Vendor\Models\Vendor;

/**
 * Reads a shop's ordering options from its template settings, with the
 * defaults a shop gets when the owner has not set them.
 */
final readonly class ShopOrderSettings
{
    public const MAX_QUANTITY_PER_ITEM = 20;

    public function __construct(private Vendor $vendor) {}

    /**
     * @return list<Fulfilment>
     */
    public function fulfilmentOptions(): array
    {
        $options = [];

        if ($this->setting('pickup_enabled', true)) {
            $options[] = Fulfilment::Pickup;
        }

        if ($this->setting('delivery_enabled', false)) {
            $options[] = Fulfilment::Delivery;
        }

        return $options === [] ? [Fulfilment::Pickup] : $options;
    }

    public function deliveryFeePaise(): int
    {
        return (int) $this->setting('delivery_fee_paise', 0);
    }

    public function minimumOrderPaise(): int
    {
        return (int) $this->setting('minimum_order_paise', 0);
    }

    public function pickupInstructions(): ?string
    {
        $instructions = $this->setting('pickup_instructions');

        return filled($instructions) ? (string) $instructions : null;
    }

    private function setting(string $key, mixed $default = null): mixed
    {
        return ($this->vendor->settings ?? [])[$key] ?? $default;
    }
}

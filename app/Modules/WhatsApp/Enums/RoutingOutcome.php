<?php

namespace App\Modules\WhatsApp\Enums;

enum RoutingOutcome: string
{
    case Routed = 'routed';

    /**
     * The sender must choose a shop: a customer on the central number without a shop code,
     * or a member who belongs to several shops.
     */
    case NeedsShopSelection = 'needs_shop_selection';

    /**
     * The message arrived on a number that is neither the central number nor an active vendor channel.
     */
    case UnknownReceivingNumber = 'unknown_receiving_number';

    case StatusUpdate = 'status_update';
}

<?php

namespace App\Modules\WhatsApp\Enums;

enum RoutingOutcome: string
{
    case Routed = 'routed';

    /**
     * A message on the central number that names no shop code, follows no open
     * shop session and replies to no shop message; the central account's own
     * bots answer it.
     */
    case NeedsShopSelection = 'needs_shop_selection';

    /**
     * The message arrived on a number that is neither the central number nor an active vendor channel.
     */
    case UnknownReceivingNumber = 'unknown_receiving_number';

    case StatusUpdate = 'status_update';
}

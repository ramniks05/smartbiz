<?php

namespace App\Modules\WhatsApp\Enums;

enum InboundEventType: string
{
    /**
     * A message sent by a customer or seller.
     */
    case Message = 'message';

    /**
     * A delivery status update (sent, delivered, read, failed) for a message we sent.
     */
    case Status = 'status';
}

<?php

namespace App\Modules\Vendor\Enums;

enum ChannelType: string
{
    /**
     * The shared Digital Creatorss WhatsApp number; the vendor is identified by shop code.
     */
    case Central = 'central';

    /**
     * The vendor's own WhatsApp Business number, onboarded through the existing portal.
     */
    case Dedicated = 'dedicated';
}

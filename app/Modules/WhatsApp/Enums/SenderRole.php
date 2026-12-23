<?php

namespace App\Modules\WhatsApp\Enums;

enum SenderRole: string
{
    case Customer = 'customer';

    /**
     * A verified owner, staff or delivery member of the vendor.
     */
    case Member = 'member';
}

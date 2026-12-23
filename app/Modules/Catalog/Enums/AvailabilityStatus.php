<?php

namespace App\Modules\Catalog\Enums;

enum AvailabilityStatus: string
{
    case Available = 'available';
    case SoldOut = 'sold_out';
    case PreOrder = 'pre_order';
}

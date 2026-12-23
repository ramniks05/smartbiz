<?php

namespace App\Modules\Vendor\Enums;

enum VendorMemberRole: string
{
    case Owner = 'owner';
    case Staff = 'staff';
    case Delivery = 'delivery';
}

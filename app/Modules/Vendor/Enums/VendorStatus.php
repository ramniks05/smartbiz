<?php

namespace App\Modules\Vendor\Enums;

enum VendorStatus: string
{
    case Onboarding = 'onboarding';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';
}

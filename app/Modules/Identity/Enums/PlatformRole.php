<?php

namespace App\Modules\Identity\Enums;

enum PlatformRole: string
{
    case SuperAdmin = 'super_admin';
    case Support = 'support';
}

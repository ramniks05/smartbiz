<?php

namespace App\Modules\Ordering\Enums;

enum Fulfilment: string
{
    case Pickup = 'pickup';
    case Delivery = 'delivery';
}

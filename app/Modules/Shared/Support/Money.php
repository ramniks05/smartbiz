<?php

namespace App\Modules\Shared\Support;

/**
 * Formats paise amounts as rupees for customers and owners, e.g. "₹120" or "₹89.50".
 */
final class Money
{
    public static function format(int $paise): string
    {
        $rupees = $paise / 100;

        return '₹'.($paise % 100 === 0 ? number_format($rupees, 0) : number_format($rupees, 2));
    }
}

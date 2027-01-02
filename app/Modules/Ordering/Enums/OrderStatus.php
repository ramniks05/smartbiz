<?php

namespace App\Modules\Ordering\Enums;

enum OrderStatus: string
{
    case Placed = 'placed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Ready = 'ready';
    case OutForDelivery = 'out_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Placed, self::Accepted, self::Ready, self::OutForDelivery];
    }

    public function label(string $language = 'hi'): string
    {
        if ($language === 'en') {
            return match ($this) {
                self::Placed => 'new',
                self::Accepted => 'accepted',
                self::Rejected => 'rejected',
                self::Ready => 'ready',
                self::OutForDelivery => 'out for delivery',
                self::Completed => 'completed',
                self::Cancelled => 'cancelled',
            };
        }

        return match ($this) {
            self::Placed => 'naya',
            self::Accepted => 'accepted',
            self::Rejected => 'rejected',
            self::Ready => 'ready',
            self::OutForDelivery => 'delivery par',
            self::Completed => 'poora',
            self::Cancelled => 'cancelled',
        };
    }

    /**
     * Orders that never became a sale.
     *
     * @return list<self>
     */
    public static function unsold(): array
    {
        return [self::Rejected, self::Cancelled];
    }

    /**
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Placed => [self::Accepted, self::Rejected, self::Cancelled],
            self::Accepted => [self::Ready, self::OutForDelivery, self::Completed, self::Cancelled],
            self::Ready => [self::OutForDelivery, self::Completed, self::Cancelled],
            self::OutForDelivery => [self::Completed, self::Cancelled],
            self::Rejected, self::Completed, self::Cancelled => [],
        };
    }

    public function canMoveTo(self $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }
}

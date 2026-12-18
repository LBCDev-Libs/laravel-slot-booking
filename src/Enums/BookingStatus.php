<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Completed = 'completed';

    public function occupiesCapacity(): bool
    {
        return $this === self::Pending || $this === self::Confirmed;
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Confirmed, self::Cancelled], true),
            self::Confirmed => in_array($next, [self::Cancelled, self::NoShow, self::Completed], true),
            default => false,
        };
    }
}

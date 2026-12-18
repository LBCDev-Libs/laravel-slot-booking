<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking;

use LBCDev\ScheduleCore\Slots\Slot;

final readonly class AvailableSlot
{
    public int $capacity;

    public int $remaining;

    public function __construct(public Slot $slot, public int $booked)
    {
        $this->capacity = $slot->capacity;
        $this->remaining = max(0, $this->capacity - $booked);
    }

    public function isAvailable(): bool
    {
        return $this->remaining > 0;
    }
}

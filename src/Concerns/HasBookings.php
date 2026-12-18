<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use LBCDev\SlotBooking\Models\Booking;

trait HasBookings
{
    public function bookingsMade(): MorphMany
    {
        return $this->morphMany(Booking::class, 'booker');
    }
}

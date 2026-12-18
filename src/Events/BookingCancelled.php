<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use LBCDev\SlotBooking\Models\Booking;

final readonly class BookingCancelled implements ShouldDispatchAfterCommit
{
    public function __construct(public Booking $booking, public ?string $reason = null) {}
}

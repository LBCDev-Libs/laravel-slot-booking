<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use LBCDev\SlotBooking\Models\Booking;

trait IsBookable
{
    public function bookings(): MorphMany
    {
        return $this->morphMany(Booking::class, 'bookable');
    }

    public function slotDurationMinutes(): int
    {
        return (int) ($this->slot_duration_minutes ?? config('slot-booking.defaults.slot_duration_minutes', 60));
    }

    public function slotStepMinutes(): int
    {
        return (int) ($this->slot_step_minutes ?? config('slot-booking.defaults.slot_step_minutes') ?? $this->slotDurationMinutes());
    }

    public function slotCapacity(): int
    {
        return (int) ($this->slot_capacity ?? config('slot-booking.defaults.slot_capacity', 1));
    }

    public function bookingMinNoticeMinutes(): int
    {
        return (int) ($this->booking_min_notice_minutes ?? config('slot-booking.defaults.booking_min_notice_minutes', 0));
    }

    public function bookingMaxAdvanceDays(): ?int
    {
        $days = $this->booking_max_advance_days ?? config('slot-booking.defaults.booking_max_advance_days');

        return $days === null ? null : (int) $days;
    }

    public function bookingTimezone(): string
    {
        return config('slot-booking.timezone') ?? config('app.timezone');
    }
}

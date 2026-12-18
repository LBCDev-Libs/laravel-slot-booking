<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Contracts;

use LBCDev\ScheduleCore\Schedule;

interface Bookable
{
    public function bookingSchedule(): Schedule;

    public function slotDurationMinutes(): int;

    public function slotStepMinutes(): int;

    public function slotCapacity(): int;

    public function bookingMinNoticeMinutes(): int;

    public function bookingMaxAdvanceDays(): ?int;
}

<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Tests;

use Illuminate\Database\Eloquent\Model;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use LBCDev\SlotBooking\Concerns\HasBookings;
use LBCDev\SlotBooking\Concerns\IsBookable;
use LBCDev\SlotBooking\Contracts\Bookable;

class Court extends Model implements Bookable
{
    use HasBookings;
    use IsBookable;

    protected $guarded = [];

    public function bookingSchedule(): Schedule
    {
        $week = new WeeklySchedule(array_fill(1, 5, DaySchedule::custom(['09:00-14:00'])));
        $exceptions = $this->closed_date
            ? [new ScheduleException($this->closed_date, DaySchedule::closed())]
            : [];

        return new Schedule($week, $exceptions, $this->bookingTimezone());
    }
}

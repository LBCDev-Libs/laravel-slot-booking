<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use LBCDev\SlotBooking\Enums\BookingStatus;
use LBCDev\SlotBooking\Models\Booking;

class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        $start = now()->addDay()->startOfHour();

        return [
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'quantity' => 1,
            'status' => BookingStatus::Confirmed,
            'reference' => strtoupper(Str::random(config('slot-booking.reference_length'))),
        ];
    }
}

<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use LBCDev\SlotBooking\Enums\BookingStatus;
use LBCDev\SlotBooking\Events\BookingCancelled;
use LBCDev\SlotBooking\Events\BookingCreated;
use LBCDev\SlotBooking\Exceptions\InvalidBookingTransitionException;
use LBCDev\SlotBooking\Exceptions\SlotNotAvailableException;
use LBCDev\SlotBooking\Models\Booking;
use LBCDev\SlotBooking\SlotBooking;
use PHPUnit\Framework\Attributes\DataProvider;

class SlotBookingTest extends TestCase
{
    private SlotBooking $service;

    private Court $court;

    private Carbon $start;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(SlotBooking::class);
        $this->court = Court::create();
        $this->start = Carbon::parse('2025-01-06 09:00 UTC');
    }

    public function test_duration_defaults_to_hour_and_step_follows_duration(): void
    {
        $slots = $this->service->availableSlots($this->court, '2025-01-06');
        $this->assertCount(5, $slots);
        $this->assertEquals($this->start, $slots->first()->slot->start);
        $this->assertSame('14:00', $slots->last()->slot->end->format('H:i'));

        $this->court->update(['slot_duration_minutes' => 30]);
        $this->assertCount(10, $this->service->availableSlots($this->court, $this->start));
    }

    public function test_booking_relations_events_and_cancellation(): void
    {
        Event::fake([BookingCreated::class, BookingCancelled::class]);
        $booker = Court::create();
        $booking = $this->service->book($this->court, $this->start, $booker, attrs: [
            'notes' => 'Dobles',
            'meta' => ['team' => 2],
            'status' => 'cancelled',
        ]);
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertSame('Dobles', $booking->notes);
        $this->assertTrue($booking->fresh()->bookable->is($this->court));
        $this->assertTrue($booking->fresh()->booker->is($booker));
        $this->assertTrue($booker->bookingsMade()->sole()->is($booking));
        $this->assertTrue($this->court->bookings()->active()->sole()->is($booking));
        $this->assertFalse($this->service->availableSlots($this->court, $this->start)->first()->isAvailable());
        Event::assertDispatched(BookingCreated::class, fn ($event) => $event->booking->is($booking));

        $this->service->cancel($booking, 'Lluvia');
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->assertSame(['team' => 2, 'cancellation_reason' => 'Lluvia'], $booking->fresh()->meta);
        $this->assertTrue($this->service->availableSlots($this->court, $this->start)->first()->isAvailable());
        Event::assertDispatched(BookingCancelled::class, fn ($event) => $event->reason === 'Lluvia');
    }

    public function test_capacity_and_references(): void
    {
        $this->court->update(['slot_capacity' => 2]);
        $first = $this->service->book($this->court, $this->start);
        $slot = $this->service->availableSlots($this->court, $this->start)->first();
        $this->assertSame([2, 1, 1], [$slot->capacity, $slot->booked, $slot->remaining]);
        $this->assertRejected('quantity_exceeded', $this->start, 2);
        $second = $this->service->book($this->court, $this->start);
        $this->assertNotSame($first->reference, $second->reference);
        $this->assertSame(10, strlen($second->reference));
        $this->assertRejected('slot_full', $this->start);
        $this->assertSame(2, Booking::count());
    }

    public function test_partial_overlap_and_adjacent_slots(): void
    {
        $this->court->update(['slot_duration_minutes' => 30, 'slot_capacity' => 2]);
        $this->service->book($this->court, $this->start->copy()->addMinutes(30), quantity: 2);
        $this->court->update(['slot_duration_minutes' => 60]);
        $slots = $this->service->availableSlots($this->court, $this->start);
        $this->assertSame(2, $slots[0]->booked);
        $this->assertSame(0, $slots[1]->booked);
        $this->assertRejected('slot_full', $this->start);
    }

    public function test_factory_and_overlapping_step(): void
    {
        $this->court->update(['slot_step_minutes' => 30]);
        Booking::factory()->for($this->court, 'bookable')->create([
            'starts_at' => $this->start,
            'ends_at' => $this->start->copy()->addHour(),
        ]);
        $slots = $this->service->availableSlots($this->court, $this->start);
        $this->assertCount(9, $slots);
        $this->assertSame([1, 1, 0], $slots->take(3)->pluck('booked')->all());
    }

    public static function invalidStarts(): array
    {
        return [
            ['2025-01-06 09:15'],
            ['2025-01-06 09:00:01'],
            ['2025-01-11 09:00'],
            ['2025-01-07 09:00'],
        ];
    }

    #[DataProvider('invalidStarts')]
    public function test_alignment_closed_days_and_exceptions(string $start): void
    {
        $this->court->update(['closed_date' => '2025-01-07']);
        $this->assertRejected('slot_not_found', Carbon::parse($start));
        $this->assertSame(0, Booking::count());
    }

    public function test_booking_window_is_inclusive(): void
    {
        $this->court->update(['booking_min_notice_minutes' => 180, 'booking_max_advance_days' => 1]);
        $this->assertRejected('too_soon', $this->start);
        $this->assertRejected('too_far', $this->start->copy()->addDays(2));
        $days = $this->service->availableSlotsForRange($this->court, '2025-01-06', '2025-01-08');
        $this->assertSame(['2025-01-06' => 4, '2025-01-07' => 5, '2025-01-08' => 0], $days->map->count()->all());
        $this->service->book($this->court, $this->start->copy()->addHour());
        $this->service->book($this->court, $this->start->copy()->addDay());
        $this->assertSame(2, Booking::count());
    }

    public function test_range_keeps_closed_days_and_uses_supplied_clock(): void
    {
        $days = $this->service->availableSlotsForRange($this->court, '2025-01-10', '2025-01-12', Carbon::parse('2025-01-10 12:00'));
        $this->assertSame(['2025-01-10' => 2, '2025-01-11' => 0, '2025-01-12' => 0], $days->map->count()->all());
    }

    public function test_zero_quantity_and_past_slots_are_rejected(): void
    {
        $this->assertRejected('quantity_exceeded', $this->start, 0);
        $this->assertRejected('too_soon', $this->start->copy()->subWeek());
    }

    public function test_pending_occupies_capacity_and_stale_transition_fails(): void
    {
        config(['slot-booking.initial_status' => 'pending']);
        $booking = $this->service->book($this->court, $this->start);
        $stale = $booking->fresh();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertRejected('slot_full', $this->start);
        $this->service->confirm($booking);
        $this->service->complete($booking);
        $this->assertSame(BookingStatus::Completed, $booking->status);
        $this->assertSame(0, Booking::active()->count());

        $this->expectException(InvalidBookingTransitionException::class);
        $this->service->cancel($stale);
    }

    public function test_no_show_is_terminal(): void
    {
        $booking = $this->service->book($this->court, $this->start);
        $this->service->markNoShow($booking);
        $this->assertSame(BookingStatus::NoShow, $booking->status);

        $this->expectException(InvalidBookingTransitionException::class);
        $this->service->confirm($booking);
    }

    public function test_madrid_slots_are_stored_in_utc(): void
    {
        config(['slot-booking.timezone' => 'Europe/Madrid']);
        $slot = $this->service->availableSlots($this->court, '2025-01-06')->first()->slot;
        $this->assertSame('09:00 +01:00', $slot->start->format('H:i P'));
        $booking = $this->service->book($this->court, Carbon::parse('2025-01-06 08:00 UTC'))->fresh();
        $this->assertSame('2025-01-06 08:00:00', $booking->getRawOriginal('starts_at'));
        $this->assertSame('09:00 +00:00', $booking->ends_at->format('H:i P'));
        $this->assertRejected('slot_full', Carbon::parse('2025-01-06 09:00 Europe/Madrid'));
    }

    private function assertRejected(string $code, Carbon $start, int $quantity = 1): void
    {
        try {
            $this->service->book($this->court, $start, quantity: $quantity);
            $this->fail('Expected '.$code);
        } catch (SlotNotAvailableException $exception) {
            $this->assertSame($code, $exception->getErrorCode());
            $this->assertSame(__('slot-booking::errors.'.$code), $exception->getMessage());
        }
    }
}

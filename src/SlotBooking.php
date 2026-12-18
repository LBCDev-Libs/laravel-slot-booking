<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\Slots\Slot;
use LBCDev\ScheduleCore\Slots\SlotGenerator;
use LBCDev\SlotBooking\Contracts\Bookable;
use LBCDev\SlotBooking\Enums\BookingStatus;
use LBCDev\SlotBooking\Events\BookingCancelled;
use LBCDev\SlotBooking\Events\BookingCreated;
use LBCDev\SlotBooking\Exceptions\InvalidBookingTransitionException;
use LBCDev\SlotBooking\Exceptions\SlotNotAvailableException;
use LBCDev\SlotBooking\Models\Booking;
use LogicException;

final class SlotBooking
{
    /** @return Collection<int, AvailableSlot> */
    public function availableSlots(Bookable $recurso, DateTimeInterface|string $fecha, ?DateTimeInterface $ahora = null): Collection
    {
        return $this->availableSlotsForRange($recurso, $fecha, $fecha, $ahora)->first();
    }

    /** @return Collection<string, Collection<int, AvailableSlot>> */
    public function availableSlotsForRange(
        Bookable $recurso,
        DateTimeInterface|string $desde,
        DateTimeInterface|string $hasta,
        ?DateTimeInterface $ahora = null,
    ): Collection {
        $model = $this->resource($recurso);
        $schedule = $recurso->bookingSchedule();
        $ahora ??= now();
        $days = $this->generator($recurso, $schedule)->forRange($desde, $hasta, $ahora);
        $first = $schedule->localDate($desde);
        $end = $schedule->localDate($hasta)->modify('+1 day');
        $bookings = Booking::on($model->getConnectionName())->whereMorphedTo('bookable', $model)
            ->active()->between($first, $end)->get(['starts_at', 'ends_at', 'quantity'])
            ->toBase()->map(fn (Booking $booking) => [
                'start' => $booking->starts_at,
                'end' => $booking->ends_at,
                'quantity' => $booking->quantity,
            ]);
        $limit = $this->lastDate($recurso, $schedule, $ahora);

        return collect($days)->map(function (array $slots, string $date) use ($bookings, $limit, $ahora) {
            if ($slots === [] || ($limit !== null && $date > $limit)) {
                return collect();
            }

            $first = $slots[0]->start;
            $end = $slots[array_key_last($slots)]->end;
            $daily = $bookings->filter(fn (array $row) => $row['start'] < $end && $row['end'] > $first);

            return collect($slots)->filter(fn (Slot $slot) => $slot->start >= $ahora)
                ->values()->map(function (Slot $slot) use ($daily) {
                    $booked = $daily->sum(fn (array $row) => $row['start'] < $slot->end
                        && $row['end'] > $slot->start ? $row['quantity'] : 0);

                    return new AvailableSlot($slot, $booked);
                });
        });
    }

    public function book(
        Bookable $recurso,
        DateTimeInterface $inicio,
        ?Model $booker = null,
        int $quantity = 1,
        array $attrs = [],
    ): Booking {
        $model = $this->resource($recurso);
        if ($booker !== null && ! $booker->exists) {
            throw new InvalidArgumentException('Save the booker first.');
        }

        return $model->getConnection()->transaction(function () use ($model, $inicio, $booker, $quantity, $attrs) {
            $resource = $this->lock($model);
            $schedule = $resource->bookingSchedule();
            $now = now();
            $limit = $this->lastDate($resource, $schedule, $now);
            if ($limit !== null && $schedule->localDate($inicio)->format('Y-m-d') > $limit) {
                throw new SlotNotAvailableException('too_far');
            }

            $matches = static fn (Slot $slot) => $slot->start == $inicio;
            $slots = $this->generator($resource, $schedule)->forDate($inicio, $now);
            $slot = collect($slots)->first($matches);
            if (! $slot) {
                $all = $this->generator($resource, $schedule, false)->forDate($inicio, $now);
                throw new SlotNotAvailableException(collect($all)->contains($matches) ? 'too_soon' : 'slot_not_found');
            }

            if ($inicio < $now) {
                throw new SlotNotAvailableException('too_soon');
            }

            $booked = Booking::on($resource->getConnectionName())->whereMorphedTo('bookable', $resource)
                ->active()->between($slot->start, $slot->end)->lockForUpdate()->get(['quantity'])->sum('quantity');
            $availability = new AvailableSlot($slot, $booked);
            if (! $availability->isAvailable()) {
                throw new SlotNotAvailableException('slot_full');
            }

            if ($quantity < 1 || $quantity > $availability->remaining || $quantity > 32767) {
                throw new SlotNotAvailableException('quantity_exceeded');
            }

            $status = BookingStatus::from(config('slot-booking.initial_status'));
            $length = (int) config('slot-booking.reference_length');
            if (! $status->occupiesCapacity() || $length < 1 || $length > 255) {
                throw new InvalidArgumentException('Invalid initial_status or reference_length.');
            }

            $booking = (new Booking)->setConnection($resource->getConnectionName());
            $booking->bookable()->associate($resource);
            if ($booker !== null) {
                $booking->booker()->associate($booker);
            }

            $booking->starts_at = $slot->start;
            $booking->ends_at = $slot->end;
            $booking->quantity = $quantity;
            $booking->status = $status;
            $booking->notes = $attrs['notes'] ?? null;
            $booking->meta = $attrs['meta'] ?? null;
            $this->insertWithReference($booking, $length);
            event(new BookingCreated($booking));

            return $booking;
        }, 3);
    }

    public function cancel(Booking $reserva, ?string $motivo = null): Booking
    {
        return $this->transition($reserva, BookingStatus::Cancelled, $motivo);
    }

    public function confirm(Booking $reserva): Booking
    {
        return $this->transition($reserva, BookingStatus::Confirmed);
    }

    public function markNoShow(Booking $reserva): Booking
    {
        return $this->transition($reserva, BookingStatus::NoShow);
    }

    public function complete(Booking $reserva): Booking
    {
        return $this->transition($reserva, BookingStatus::Completed);
    }

    private function transition(Booking $booking, BookingStatus $next, ?string $reason = null): Booking
    {
        $updated = $booking->getConnection()->transaction(function () use ($booking, $next, $reason) {
            $current = $this->lock($booking);
            if (! $current->status->canTransitionTo($next)) {
                throw new InvalidBookingTransitionException($current->status, $next);
            }

            $current->status = $next;
            if ($next === BookingStatus::Cancelled) {
                $current->cancelled_at = now();
                if ($reason !== null) {
                    $current->meta = array_merge($current->meta ?? [], ['cancellation_reason' => $reason]);
                }
            }

            $this->persist($current);
            if ($next === BookingStatus::Cancelled) {
                event(new BookingCancelled($current, $reason));
            }

            return $current;
        }, 3);

        return $booking->setRawAttributes($updated->getAttributes(), true);
    }

    private function insertWithReference(Booking $booking, int $length): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $booking->reference = strtoupper(Str::random($length));

            try {
                // A savepoint lets PostgreSQL recover from a reference collision.
                $booking->getConnection()->transaction(fn () => $this->persist($booking));

                return;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 3 || $booking->exists || ! str_contains(strtolower($exception->getMessage()), 'reference')) {
                    throw $exception;
                }
            }
        }
    }

    private function persist(Booking $booking): void
    {
        if (! $booking->save()) {
            throw new LogicException('Booking save was vetoed.');
        }
    }

    private function resource(Bookable $resource): Model&Bookable
    {
        if (! $resource instanceof Model || ! $resource->exists) {
            throw new InvalidArgumentException('A persisted Eloquent resource is required.');
        }

        return $resource;
    }

    private function lock(Model $model): Model
    {
        $connection = $model->getConnection();
        if ($connection->getDriverName() === 'sqlite') {
            // Acquire the SQLite writer lock before reading, without updating any row.
            $connection->table($model->getTable())->whereRaw('0 = 1')->update([$model->getKeyName() => 0]);
        }

        return $model->newQuery()->lockForUpdate()->findOrFail($model->getKey());
    }

    private function generator(Bookable $resource, Schedule $schedule, bool $notice = true): SlotGenerator
    {
        return new SlotGenerator(
            $schedule,
            $resource->slotDurationMinutes(),
            $resource->slotStepMinutes(),
            $resource->slotCapacity(),
            $notice ? $resource->bookingMinNoticeMinutes() : 0,
        );
    }

    private function lastDate(Bookable $resource, Schedule $schedule, DateTimeInterface $now): ?string
    {
        $days = $resource->bookingMaxAdvanceDays();

        if ($days !== null && $days < 0) {
            throw new InvalidArgumentException('Maximum advance days must be non-negative.');
        }

        return $days === null ? null : $schedule->localDate($now)->modify("+{$days} days")->format('Y-m-d');
    }
}

<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LBCDev\SlotBooking\Casts\UtcDateTime;
use LBCDev\SlotBooking\Database\Factories\BookingFactory;
use LBCDev\SlotBooking\Enums\BookingStatus;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = ['notes', 'meta'];

    protected $casts = [
        'starts_at' => UtcDateTime::class,
        'ends_at' => UtcDateTime::class,
        'cancelled_at' => UtcDateTime::class,
        'quantity' => 'integer',
        'status' => BookingStatus::class,
        'meta' => 'array',
    ];

    protected static function newFactory(): BookingFactory
    {
        return BookingFactory::new();
    }

    public function getTable(): string
    {
        return config('slot-booking.table_names.bookings', 'bookings');
    }

    public function bookable(): MorphTo
    {
        return $this->morphTo();
    }

    public function booker(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value]);
    }

    public function scopeBetween(Builder $query, DateTimeInterface $from, DateTimeInterface $to): Builder
    {
        return $query->where('starts_at', '<', UtcDateTime::format($to))
            ->where('ends_at', '>', UtcDateTime::format($from));
    }
}

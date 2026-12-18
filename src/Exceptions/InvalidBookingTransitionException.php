<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Exceptions;

use DomainException;
use LBCDev\SlotBooking\Enums\BookingStatus;

final class InvalidBookingTransitionException extends DomainException
{
    public function __construct(public readonly BookingStatus $from, public readonly BookingStatus $to)
    {
        parent::__construct(__('slot-booking::errors.invalid_transition', [
            'from' => $from->value,
            'to' => $to->value,
        ]));
    }

    public function getErrorCode(): string
    {
        return 'invalid_transition';
    }
}

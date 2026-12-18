<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Exceptions;

use DomainException;

final class SlotNotAvailableException extends DomainException
{
    public function __construct(private readonly string $errorCode)
    {
        parent::__construct(__('slot-booking::errors.'.$errorCode));
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}

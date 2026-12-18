<?php

declare(strict_types=1);

namespace LBCDev\SlotBooking\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

final class UtcDateTime implements CastsAttributes
{
    public bool $withoutObjectCaching = true;

    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->utc();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : self::format($value);
    }

    public static function format(DateTimeInterface|string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->utc()->toDateTimeString();
    }
}

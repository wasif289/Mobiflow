<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Illuminate\Support\Carbon;

final class ShopClock
{
    private const FALLBACK = 'Asia/Karachi';

    private static ?string $timezone = null;

    private static ?string $previousDefaultTimezone = null;

    public static function apply(?string $timezone): void
    {
        if (self::$previousDefaultTimezone === null) {
            self::$previousDefaultTimezone = date_default_timezone_get();
        }

        $resolved = ($timezone && in_array($timezone, \DateTimeZone::listIdentifiers(), true))
            ? $timezone
            : self::FALLBACK;

        self::$timezone = $resolved;
        date_default_timezone_set($resolved);
    }

    public static function timezone(): string
    {
        return self::$timezone ?? self::FALLBACK;
    }

    /** A UTC time converted to the shop's timezone, for showing to people. */
    public static function local(\DateTimeInterface|string|null $time): ?\Carbon\CarbonInterface
    {
        return $time === null ? null : Carbon::parse($time)->setTimezone(self::timezone());
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::timezone());
    }

    public static function todayString(): string
    {
        return self::now()->toDateString();
    }

    public static function reset(): void
    {
        self::$timezone = null;

        if (self::$previousDefaultTimezone !== null) {
            date_default_timezone_set(self::$previousDefaultTimezone);
            self::$previousDefaultTimezone = null;
        }
    }
}

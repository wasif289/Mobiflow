<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;


final class ShopClock
{
    private const FALLBACK = 'Asia/Karachi';

    private static ?string $timezone = null;

    public static function apply(?string $timezone): void
    {
        self::$timezone = ($timezone && in_array($timezone, \DateTimeZone::listIdentifiers(), true))
            ? $timezone
            : self::FALLBACK;
    }

    public static function timezone(): string
    {
        return self::$timezone ?? self::FALLBACK;
    }

    /** A UTC time converted to the shop's timezone, for showing to people. */
    public static function local(\DateTimeInterface|string|null $time): ?\Carbon\CarbonInterface
    {
        return $time === null ? null : \Illuminate\Support\Carbon::parse($time)->setTimezone(self::timezone());
    }

    public static function reset(): void
    {
        self::$timezone = null;
    }
}

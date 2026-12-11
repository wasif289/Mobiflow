<?php
declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

/**
 * Countries a shop can pick at sign-up, with the currency and time zone it gets by default.
 * The owner can change currency and time zone later in Shop settings. Pakistan first: it is the home market.
 */
final class Locales
{
    /** code => [name, currency, time zone] */
    public const COUNTRIES = [
        'PK' => ['Pakistan', 'PKR', 'Asia/Karachi'],
        'AE' => ['United Arab Emirates', 'AED', 'Asia/Dubai'],
        'SA' => ['Saudi Arabia', 'SAR', 'Asia/Riyadh'],
        'QA' => ['Qatar', 'QAR', 'Asia/Qatar'],
        'KW' => ['Kuwait', 'KWD', 'Asia/Kuwait'],
        'OM' => ['Oman', 'OMR', 'Asia/Muscat'],
        'BH' => ['Bahrain', 'BHD', 'Asia/Bahrain'],
        'AF' => ['Afghanistan', 'AFN', 'Asia/Kabul'],
        'BD' => ['Bangladesh', 'BDT', 'Asia/Dhaka'],
        'IN' => ['India', 'INR', 'Asia/Kolkata'],
        'LK' => ['Sri Lanka', 'LKR', 'Asia/Colombo'],
        'NP' => ['Nepal', 'NPR', 'Asia/Kathmandu'],
        'MY' => ['Malaysia', 'MYR', 'Asia/Kuala_Lumpur'],
        'ID' => ['Indonesia', 'IDR', 'Asia/Jakarta'],
        'TR' => ['Türkiye', 'TRY', 'Europe/Istanbul'],
        'EG' => ['Egypt', 'EGP', 'Africa/Cairo'],
        'NG' => ['Nigeria', 'NGN', 'Africa/Lagos'],
        'KE' => ['Kenya', 'KES', 'Africa/Nairobi'],
        'ZA' => ['South Africa', 'ZAR', 'Africa/Johannesburg'],
        'GB' => ['United Kingdom', 'GBP', 'Europe/London'],
        'IE' => ['Ireland', 'EUR', 'Europe/Dublin'],
        'DE' => ['Germany', 'EUR', 'Europe/Berlin'],
        'FR' => ['France', 'EUR', 'Europe/Paris'],
        'IT' => ['Italy', 'EUR', 'Europe/Rome'],
        'ES' => ['Spain', 'EUR', 'Europe/Madrid'],
        'NL' => ['Netherlands', 'EUR', 'Europe/Amsterdam'],
        'BE' => ['Belgium', 'EUR', 'Europe/Brussels'],
        'SE' => ['Sweden', 'SEK', 'Europe/Stockholm'],
        'NO' => ['Norway', 'NOK', 'Europe/Oslo'],
        'DK' => ['Denmark', 'DKK', 'Europe/Copenhagen'],
        'US' => ['United States', 'USD', 'America/New_York'],
        'CA' => ['Canada', 'CAD', 'America/Toronto'],
        'AU' => ['Australia', 'AUD', 'Australia/Sydney'],
        'NZ' => ['New Zealand', 'NZD', 'Pacific/Auckland'],
    ];

    /** Currencies a shop can use for its own sales (its country's plus a few common ones). */
    public static function currencies(): array
    {
        return array_values(array_unique(array_merge(array_column(self::COUNTRIES, 1), ['USD', 'EUR', 'GBP'])));
    }

    public static function forCountry(string $code): array
    {
        [$name, $currency, $tz] = self::COUNTRIES[strtoupper($code)] ?? self::COUNTRIES['PK'];
        return ['country' => strtoupper($code), 'name' => $name, 'currency' => $currency, 'timezone' => $tz];
    }

    public static function validTimezone(?string $tz): bool
    {
        return $tz !== null && in_array($tz, \DateTimeZone::listIdentifiers(), true);
    }

    /** Subscription currency: Pakistani shops pay in rupees, everyone else in US dollars. */
    public static function billingCurrency(?string $country): string
    {
        return strtoupper((string) $country) === 'PK' || $country === null ? 'PKR' : 'USD';
    }
}

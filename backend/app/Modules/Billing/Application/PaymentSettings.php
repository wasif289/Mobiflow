<?php
declare(strict_types=1);

namespace App\Modules\Billing\Application;

use Illuminate\Support\Facades\Crypt;

/**
 * Online payment keys, entered by the super admin in the panel: Safepay for rupees (Pakistani shops),
 * and the gateway for US dollars (shops in other countries): Stripe, or Safepay if the account takes USD.
 * Secret keys are stored encrypted and never sent back to the browser.
 */
final class PaymentSettings
{
    private const DEFAULTS = ['provider' => 'none', 'environment' => 'sandbox', 'public_key' => '', 'secret_key' => null, 'webhook_secret' => null,
        'usd_gateway' => 'none', 'stripe_secret' => null, 'stripe_webhook_secret' => null];

    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) PlatformSettings::get('payment', []));
    }

    public static function forAdmin(): array
    {
        $p = self::all();

        return [
            'provider' => $p['provider'],
            'environment' => $p['environment'],
            'public_key' => $p['public_key'],
            'has_secret_key' => filled($p['secret_key']),
            'secret_key_hint' => self::hint($p['secret_key']),
            'has_webhook_secret' => filled($p['webhook_secret']),
            'webhook_url' => rtrim((string) config('app.url'), '/') . '/api/v1/webhooks/safepay',
            'ready' => self::safepay() !== null,
            // US dollars (shops outside Pakistan)
            'usd_gateway' => $p['usd_gateway'],
            'has_stripe_secret' => filled($p['stripe_secret']),
            'stripe_secret_hint' => self::hint($p['stripe_secret']),
            'has_stripe_webhook_secret' => filled($p['stripe_webhook_secret']),
            'stripe_webhook_url' => rtrim((string) config('app.url'), '/') . '/api/v1/webhooks/stripe',
            'usd_ready' => match ($p['usd_gateway']) { 'stripe' => self::stripe() !== null, 'safepay' => self::safepay() !== null, default => false },
        ];
    }

    public static function save(array $d): void
    {
        $p = self::all();
        foreach (['provider', 'environment', 'public_key', 'usd_gateway'] as $k) {
            array_key_exists($k, $d) && $p[$k] = trim((string) $d[$k]);
        }
        foreach (['secret_key', 'webhook_secret', 'stripe_secret', 'stripe_webhook_secret'] as $k) {
            if (filled($d[$k] ?? null)) {
                $p[$k] = Crypt::encryptString(trim((string) $d[$k]));
            }
        }
        PlatformSettings::put('payment', $p);
    }

    /** Safepay's keys in plain text, or null when Safepay is not switched on or a key is missing. */
    public static function safepay(): ?array
    {
        $p = self::all();
        if ($p['provider'] !== 'safepay' || blank($p['public_key']) || blank($p['secret_key'])) {
            return null;
        }

        try {
            return [
                'environment' => $p['environment'] === 'production' ? 'production' : 'sandbox',
                'public_key' => $p['public_key'],
                'secret_key' => Crypt::decryptString($p['secret_key']),
                'webhook_secret' => $p['webhook_secret'] ? Crypt::decryptString($p['webhook_secret']) : '',
            ];
        } catch (\Throwable) {
            return null; // APP_KEY changed: the keys must be entered again
        }
    }

    /** Stripe keys from the panel (or, for older setups, from .env), or null when not filled in. */
    public static function stripe(): ?array
    {
        $p = self::all();
        try {
            if (filled($p['stripe_secret'])) {
                return ['secret' => Crypt::decryptString($p['stripe_secret']), 'webhook_secret' => $p['stripe_webhook_secret'] ? Crypt::decryptString($p['stripe_webhook_secret']) : ''];
            }
        } catch (\Throwable) {
            return null;
        }
        return filled(config('billing.stripe.secret'))
            ? ['secret' => (string) config('billing.stripe.secret'), 'webhook_secret' => (string) config('billing.stripe.webhook_secret')] : null;
    }

    private static function hint(?string $encrypted): ?string
    {
        try {
            return $encrypted ? '••••' . substr(Crypt::decryptString($encrypted), -4) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

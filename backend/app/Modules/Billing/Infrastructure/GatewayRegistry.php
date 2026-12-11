<?php
declare(strict_types=1);

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Billing\Application\PaymentSettings;
use App\Modules\Billing\Domain\PaymentGateway;

final class GatewayRegistry
{
    /** The gateway shops pay with: Safepay when the super admin switched it on in the panel, else the one in .env. */
    public function active(): ?PaymentGateway
    {
        return $this->named('safepay') ?? $this->named((string) config('billing.gateway'));
    }

    /** The gateway for an invoice in this currency: rupees through Safepay, US dollars through the USD gateway chosen in the panel. */
    public function forCurrency(string $currency): ?PaymentGateway
    {
        if (strtoupper($currency) === 'PKR') {
            return $this->active();
        }
        return match (PaymentSettings::all()['usd_gateway'] ?? 'none') {
            'stripe' => $this->named('stripe'),
            'safepay' => $this->named('safepay'),
            default => null,
        };
    }

    public function named(string $name): ?PaymentGateway
    {
        return match ($name) {
            'safepay' => ($k = PaymentSettings::safepay())
                ? new SafepayGateway($k['environment'], $k['public_key'], $k['secret_key'], $k['webhook_secret']) : null,
            'stripe' => ($k = PaymentSettings::stripe()) ? new StripeGateway($k['secret'], $k['webhook_secret']) : null,
            default => null,
        };
    }
}

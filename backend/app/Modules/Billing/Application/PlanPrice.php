<?php
declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Tenancy\Domain\Locales;
use Illuminate\Support\Facades\DB;

/** What a plan costs in a currency: rupees for Pakistani shops, US dollars for everyone else. */
final class PlanPrice
{
    /** Price in minor units (paisa / cents) for 1 or 12 months, or null when the plan has no price in that currency. */
    public static function minor(object $plan, string $currency, int $months): ?int
    {
        [$m, $y] = strtoupper($currency) === 'USD'
            ? [$plan->price_usd_minor ?? null, $plan->yearly_price_usd_minor ?? null]
            : [$plan->price_minor, $plan->yearly_price_minor ?? null];
        if ($m === null || (int) $m <= 0) {
            return null;
        }
        return $months === 12 ? (int) ($y ?? $m * 12) : (int) $m * $months;
    }

    /** The currency a shop's subscription invoices are in. */
    public static function currencyOf(int $tenantId): string
    {
        return Locales::billingCurrency(DB::table('tenants')->where('id', $tenantId)->value('country'));
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Platform\Application\Settings;
use App\Shared\Exceptions\AppException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** What anyone may see without signing in: the product name, support contacts, sign-up open or not, legal pages. */
final class PublicController
{
    public function site(): JsonResponse
    {
        $g = Settings::general();

        return response()->json([
            'product_name' => $g['product_name'], 'support_email' => $g['support_email'], 'support_phone' => $g['support_phone'],
            'support_whatsapp' => $g['support_whatsapp'], 'company_name' => $g['company_name'], 'company_address' => $g['company_address'],
            'signup_open' => (bool) $g['signup_open'], 'trial_days' => (int) $g['trial_days'],
            'headline' => (string) ($g['site_headline'] ?? ''), 'subheadline' => (string) ($g['site_subheadline'] ?? ''),
            // Plans on the website's pricing section: the same ones shops choose from on their Billing page.
            'plans' => DB::table('plans')->where('is_active', true)->orderBy('sort_order')->orderBy('price_minor')
                ->get(['code', 'name', 'currency', 'price_minor', 'yearly_price_minor', 'price_usd_minor', 'yearly_price_usd_minor', 'max_branches', 'max_users'])
                ->map(fn ($p) => [
                    'code' => $p->code, 'name' => $p->name, 'currency' => $p->currency,
                    'monthly' => (int) $p->price_minor / 100,
                    'yearly' => $p->yearly_price_minor !== null ? (int) $p->yearly_price_minor / 100 : null,
                    'monthly_usd' => $p->price_usd_minor !== null ? (int) $p->price_usd_minor / 100 : null,
                    'yearly_usd' => $p->yearly_price_usd_minor !== null ? (int) $p->yearly_price_usd_minor / 100 : null,
                    'max_branches' => $p->max_branches !== null ? (int) $p->max_branches : null,
                    'max_users' => $p->max_users !== null ? (int) $p->max_users : null,
                ])->values(),
        ]);
    }

    /** Countries for the sign-up form, with the currency each one gets. */
    public function countries(): JsonResponse
    {
        return response()->json(collect(\App\Modules\Tenancy\Domain\Locales::COUNTRIES)
            ->map(fn ($c, $k) => ['code' => $k, 'name' => $c[0], 'currency' => $c[1], 'timezone' => $c[2]])->values());
    }

    public function legal(string $slug): JsonResponse
    {
        $p = DB::table('legal_pages')->where('slug', $slug)->first(['slug', 'title', 'body', 'updated_at']) ?? throw new AppException(404, 'NOT_FOUND', 'Page not found.');

        return response()->json($p);
    }
}

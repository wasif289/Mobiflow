<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Billing\Application\{PaymentSettings, PlatformSettings};
use App\Modules\Billing\Infrastructure\SafepayGateway;
use App\Modules\Platform\Application\{Audit, MailSettings, Settings};
use App\Shared\Exceptions\AppException;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Mail};
use Illuminate\Validation\Rule;

/** Everything the super admin sets from the panel: general, parts of the product, Safepay, email, legal pages. */
final class SettingsController
{
    private const MANUAL_DEFAULT = [
        ['key' => 'bank', 'label' => 'Bank transfer', 'details' => '', 'enabled' => false],
        ['key' => 'jazzcash', 'label' => 'JazzCash', 'details' => '', 'enabled' => false],
        ['key' => 'easypaisa', 'label' => 'Easypaisa', 'details' => '', 'enabled' => false],
    ];

    public function show(): JsonResponse
    {
        return response()->json([
            'general' => Settings::general(),
            'modules' => collect(Settings::MODULES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'on' => ! in_array($key, Settings::modulesOff(), true)])->values(),
            'manual_methods' => PlatformSettings::get('manual_methods', self::MANUAL_DEFAULT),
        ]);
    }

    public function save(Request $r): JsonResponse
    {
        $d = $r->validate([
            'general' => 'sometimes|array',
            'general.product_name' => 'sometimes|required|string|max:60',
            'general.support_email' => 'nullable|email|max:150',
            'general.support_phone' => 'nullable|string|max:30',
            'general.support_whatsapp' => 'nullable|string|max:30',
            'general.company_name' => 'nullable|string|max:120',
            'general.company_address' => 'nullable|string|max:300',
            'general.company_ntn' => 'nullable|string|max:30',
            'general.trial_days' => 'sometimes|integer|min:0|max:90',
            'general.grace_days' => 'sometimes|integer|min:0|max:30',
            'general.signup_open' => 'sometimes|boolean',
            'general.reminder_days' => 'sometimes|array|max:5',
            'general.reminder_days.*' => 'integer|min:1|max:30',
            'general.site_headline' => 'nullable|string|max:120',
            'general.site_subheadline' => 'nullable|string|max:300',
            'modules_off' => 'sometimes|array',
            'modules_off.*' => ['string', Rule::in(array_keys(Settings::MODULES))],
            'manual_methods' => 'sometimes|array|max:10',
            'manual_methods.*.key' => 'required|alpha_dash:ascii|max:20',
            'manual_methods.*.label' => 'required|string|max:40',
            'manual_methods.*.details' => 'nullable|string|max:500',
            'manual_methods.*.enabled' => 'boolean',
        ]);

        if (isset($d['general'])) {
            $g = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $d['general']);
            isset($g['reminder_days']) && $g['reminder_days'] = array_values(array_unique(array_map('intval', $g['reminder_days'])));
            Settings::saveGeneral(array_map(fn ($v) => $v ?? '', $g));
            Audit::log($r, 'settings.general', 'Changed general settings', null, null, array_keys($g));
        }
        if (array_key_exists('modules_off', $d)) {
            Settings::saveModulesOff($d['modules_off']);
            Audit::log($r, 'settings.modules', 'Parts switched off: ' . (implode(', ', $d['modules_off']) ?: 'none'));
        }
        if (isset($d['manual_methods'])) {
            PlatformSettings::put('manual_methods', array_map(fn ($m) => ['key' => $m['key'], 'label' => $m['label'], 'details' => $m['details'] ?? '', 'enabled' => (bool) ($m['enabled'] ?? false)], $d['manual_methods']));
            Audit::log($r, 'settings.manual', 'Changed manual payment methods');
        }

        return $this->show();
    }

    // ---------- Safepay ----------

    public function payment(): JsonResponse
    {
        return response()->json(PaymentSettings::forAdmin());
    }

    public function savePayment(Request $r): JsonResponse
    {
        $d = $r->validate([
            'provider' => 'required|in:none,safepay',
            'environment' => 'required|in:sandbox,production',
            'public_key' => 'nullable|string|max:200',
            'secret_key' => 'nullable|string|max:300',
            'webhook_secret' => 'nullable|string|max:300',
            'usd_gateway' => 'sometimes|in:none,stripe,safepay',
            'stripe_secret' => 'nullable|string|max:300',
            'stripe_webhook_secret' => 'nullable|string|max:300',
        ]);
        PaymentSettings::save($d);
        $after = PaymentSettings::forAdmin();
        $d['provider'] === 'safepay' && ! $after['ready'] && throw new AppException(422, 'KEYS_MISSING', 'Saved, but Safepay stays off until both the public key and the secret key are filled in.');
        ($d['usd_gateway'] ?? 'none') !== 'none' && ! $after['usd_ready'] && throw new AppException(422, 'KEYS_MISSING', 'Saved, but US-dollar payments stay off until the keys of the chosen gateway are filled in.');
        Audit::log($r, 'settings.payment', "Online payments: {$d['provider']} ({$d['environment']})");

        return response()->json($after);
    }

    public function testPayment(Request $r): JsonResponse
    {
        if ($r->input('gateway') === 'stripe') {
            $k = PaymentSettings::stripe() ?? throw new AppException(422, 'NOT_READY', 'Fill in and save the Stripe secret key first.');
            (new \App\Modules\Billing\Infrastructure\StripeGateway($k['secret'], $k['webhook_secret']))->test()
                || throw new AppException(422, 'STRIPE_REFUSED', 'Stripe did not accept this secret key, or this server cannot reach Stripe.');
            return response()->json(['ok' => true, 'message' => 'Stripe accepted the key.']);
        }
        $k = PaymentSettings::safepay() ?? throw new AppException(422, 'NOT_READY', 'Fill in and save the Safepay keys first.');
        $ok = (new SafepayGateway($k['environment'], $k['public_key'], $k['secret_key'], $k['webhook_secret']))->test();
        $ok || throw new AppException(422, 'SAFEPAY_REFUSED', "Safepay did not accept these keys ({$k['environment']}). Check that the keys belong to the same environment (Sandbox or Live), and that this server can reach the internet.");

        return response()->json(['ok' => true, 'message' => 'Safepay accepted the keys.']);
    }

    // ---------- email ----------

    public function mail(): JsonResponse
    {
        return response()->json(MailSettings::forAdmin());
    }

    public function saveMail(Request $r): JsonResponse
    {
        $d = $r->validate([
            'enabled' => 'required|boolean',
            'host' => 'nullable|string|max:150',
            'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'nullable|string|max:150',
            'password' => 'nullable|string|max:300',
            'encryption' => 'required|in:tls,ssl,none',
            'from_address' => 'nullable|email|max:150',
            'from_name' => 'nullable|string|max:100',
        ]);
        MailSettings::save($d);
        Audit::log($r, 'settings.mail', 'Changed the email settings');

        return response()->json(MailSettings::forAdmin());
    }

    public function testMail(Request $r): JsonResponse
    {
        MailSettings::apply() || throw new AppException(422, 'MAIL_OFF', 'Switch email on and fill in the server and "from" address first.');
        try {
            Mail::html('<p>This is a test email from the ' . e((string) Settings::get('product_name')) . ' admin panel. Email works.</p>',
                fn ($m) => $m->to($r->user()->email)->subject('Test email'));
        } catch (\Throwable $e) {
            throw new AppException(422, 'MAIL_FAILED', 'The email server refused: ' . mb_substr($e->getMessage(), 0, 200));
        }

        return response()->json(['ok' => true, 'message' => "Test email sent to {$r->user()->email}."]);
    }

    // ---------- legal pages ----------

    public function legal(): JsonResponse
    {
        return response()->json(DB::table('legal_pages')->orderByRaw("array_position(array['terms','privacy','refund','delivery'], slug)")->get());
    }

    public function saveLegal(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['title' => 'required|string|max:120', 'body' => 'nullable|string|max:60000']);
        DB::table('legal_pages')->where('slug', $slug)->update(['title' => $d['title'], 'body' => $d['body'] ?? '', 'updated_at' => now()])
            || throw new AppException(404, 'NOT_FOUND', 'Page not found.');
        Audit::log($r, 'settings.legal', "Edited {$d['title']}");

        return response()->json(['ok' => true]);
    }
}

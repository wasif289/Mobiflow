<?php
declare(strict_types=1);

namespace App\Modules\Platform\Application;

use App\Modules\Billing\Application\PlatformSettings;
use Illuminate\Support\Facades\Crypt;

/** The email server (SMTP), entered by the super admin in the panel instead of .env. */
final class MailSettings
{
    private const DEFAULTS = ['enabled' => false, 'host' => '', 'port' => 587, 'username' => '', 'password' => null, 'encryption' => 'tls', 'from_address' => '', 'from_name' => ''];

    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) PlatformSettings::get('mail', []));
    }

    /** For the panel: the password is never sent back, only whether one is saved. */
    public static function forAdmin(): array
    {
        $m = self::all();
        $m['has_password'] = filled($m['password']);
        unset($m['password']);

        return $m;
    }

    public static function save(array $d): void
    {
        $m = self::all();
        foreach (['enabled', 'host', 'port', 'username', 'encryption', 'from_address', 'from_name'] as $k) {
            array_key_exists($k, $d) && $m[$k] = $d[$k];
        }
        // An empty password box keeps the saved one.
        if (filled($d['password'] ?? null)) {
            $m['password'] = Crypt::encryptString((string) $d['password']);
        }
        PlatformSettings::put('mail', $m);
    }

    /** Points Laravel's mailer at the saved server. False when email is not set up. */
    public static function apply(): bool
    {
        $m = self::all();
        if (! $m['enabled'] || blank($m['host']) || blank($m['from_address'])) {
            return false;
        }

        $password = null;
        try {
            $password = $m['password'] ? Crypt::decryptString($m['password']) : null;
        } catch (\Throwable) {
            return false;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $m['host'],
            'mail.mailers.smtp.port' => (int) $m['port'],
            'mail.mailers.smtp.username' => $m['username'] ?: null,
            'mail.mailers.smtp.password' => $password,
            'mail.mailers.smtp.scheme' => $m['encryption'] === 'ssl' ? 'smtps' : null,
            'mail.from.address' => $m['from_address'],
            'mail.from.name' => $m['from_name'] ?: Settings::get('product_name'),
        ]);
        app('mail.manager')->purge('smtp');

        return true;
    }
}

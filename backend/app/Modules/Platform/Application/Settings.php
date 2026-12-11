<?php
declare(strict_types=1);

namespace App\Modules\Platform\Application;

use App\Modules\Billing\Application\PlatformSettings;

/**
 * The super admin's general settings and the "parts of the product" switches.
 * Kept in platform_settings, so they change from the panel without a deploy.
 */
final class Settings
{
    public const GENERAL = [
        'product_name' => 'MobiFlow',
        'support_email' => '',
        'support_phone' => '',
        'support_whatsapp' => '',
        'company_name' => '',
        'company_address' => '',
        'company_ntn' => '',
        'trial_days' => 14,
        'grace_days' => 3,
        'signup_open' => true,
        'reminder_days' => [7, 3, 1],
        // Website (landing page). Empty = the built-in text.
        'site_headline' => '',
        'site_subheadline' => '',
    ];

    /** Parts of the product the super admin can switch off for every shop at once. */
    public const MODULES = [
        'dashboard' => 'Dashboard',
        'sales' => 'Sales and customers',
        'purchases' => 'Purchases and suppliers',
        'inventory' => 'Inventory',
        'transfers' => 'Branch transfers',
        'accounts' => 'Accounts and vouchers',
        'expenses' => 'Expenses',
    ];

    /** The first part of the shop API path each part owns (api/v1/<this>/...). */
    private const MODULE_PATHS = [
        'dashboard' => ['dashboard'],
        'sales' => ['sales', 'customers', 'stock'],
        'purchases' => ['purchases', 'suppliers'],
        'inventory' => ['inventory'],
        'transfers' => ['transfers'],
        'accounts' => ['accounts', 'vouchers'],
        'expenses' => ['expenses', 'expense-heads'],
    ];

    public static function general(): array
    {
        $saved = PlatformSettings::get('general', []);

        return array_merge(self::GENERAL, array_intersect_key(is_array($saved) ? $saved : [], self::GENERAL));
    }

    public static function saveGeneral(array $values): array
    {
        PlatformSettings::put('general', array_merge(self::general(), array_intersect_key($values, self::GENERAL)));

        return self::general();
    }

    public static function get(string $key): mixed
    {
        return self::general()[$key] ?? null;
    }

    /** @return list<string> */
    public static function modulesOff(): array
    {
        return array_values(array_intersect((array) PlatformSettings::get('modules_off', []), array_keys(self::MODULES)));
    }

    public static function saveModulesOff(array $off): void
    {
        PlatformSettings::put('modules_off', array_values(array_intersect($off, array_keys(self::MODULES))));
    }

    /** The switched-off part a shop API path belongs to, if any. */
    public static function blockedModule(string $path): ?string
    {
        $first = explode('/', preg_replace('#^api/v1/#', '', trim($path, '/')))[0] ?? '';

        foreach (self::modulesOff() as $module) {
            if (in_array($first, self::MODULE_PATHS[$module] ?? [], true)) {
                return $module;
            }
        }

        return null;
    }
}

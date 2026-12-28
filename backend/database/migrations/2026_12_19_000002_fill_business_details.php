<?php
declare(strict_types=1);

use App\Modules\Platform\Application\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * The business and contact details the payment gateway asks to see on the website.
 * Only blank settings are filled; anything the super admin already entered stays.
 * The registered address is not set here: it must be entered in Settings -> General.
 */
return new class extends Migration {
    public function up(): void
    {
        $now = Settings::general();
        $defaults = ['company_name' => 'Zifranic Solutions', 'support_email' => 'zifranicsolutions@gmail.com', 'support_phone' => '03408042024'];
        $fill = array_filter($defaults, fn ($v, $k) => blank($now[$k] ?? ''), ARRAY_FILTER_USE_BOTH);
        $fill && Settings::saveGeneral($fill);
    }

    /** Nothing to undo: the values may have been edited since. */
    public function down(): void {}
};

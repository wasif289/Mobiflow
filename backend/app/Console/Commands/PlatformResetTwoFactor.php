<?php
declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Platform\Infrastructure\SuperAdmin;
use Illuminate\Console\Command;

/** For a super admin who lost the phone with the authenticator app. */
final class PlatformResetTwoFactor extends Command
{
    protected $signature = 'platform:reset-2fa {email}';
    protected $description = "Switch off a super admin's two-step sign-in so they can set it up again";

    public function handle(): int
    {
        $a = SuperAdmin::where('email', strtolower((string) $this->argument('email')))->first();
        if (! $a) {
            $this->error('No super admin with that email.');
            return self::FAILURE;
        }
        $a->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'is_active' => true])->save();
        $a->tokens()->delete();
        $this->info("Two-step sign-in reset for {$a->email}. They set it up again at the next sign-in.");
        return self::SUCCESS;
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Platform\Application\{Audit, Settings};
use App\Modules\Platform\Infrastructure\{SuperAdmin, Totp};
use App\Shared\Exceptions\AppException;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Hash;

final class PlatformAuthController
{
    /**
     * Email + password, then (when the admin has two-step sign-in) the 6-digit code.
     * Without the code the answer is {two_factor: true} and no token.
     */
    public function login(Request $r): JsonResponse
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string', 'code' => 'nullable|string|max:10']);
        $a = SuperAdmin::where('email', strtolower($d['email']))->first();
        if (! $a || ! Hash::check($d['password'], $a->password)) {
            throw new AppException(401, 'INVALID_CREDENTIALS', 'Wrong email or password.');
        }
        $a->is_active || throw new AppException(403, 'ADMIN_DISABLED', 'This admin account is switched off.');

        if ($a->hasTwoFactor()) {
            if (blank($d['code'] ?? null)) {
                return response()->json(['two_factor' => true]);
            }
            Totp::verify((string) $a->two_factor_secret, (string) $d['code'])
                || throw new AppException(422, 'INVALID_CODE', 'That code is not right. Check the time on your phone and try again.', ['code' => ['Wrong code']]);
        }

        $a->forceFill(['last_login_at' => now()])->save();
        $r->setUserResolver(fn () => $a);
        Audit::log($r, 'admin.login', "{$a->email} signed in");

        return response()->json(['token' => $a->createToken('platform', ['platform'])->plainTextToken, 'admin' => $this->admin($a)]);
    }

    public function me(Request $r): JsonResponse
    {
        return response()->json(['admin' => $this->admin($r->user()), 'product_name' => Settings::get('product_name')]);
    }

    public function logout(Request $r): JsonResponse
    {
        $r->user()->currentAccessToken()->delete();
        return response()->json(null, 204);
    }

    /** Step 1 of two-step sign-in: a new secret and the QR link for the authenticator app. */
    public function setupTwoFactor(Request $r): JsonResponse
    {
        $a = $r->user();
        $a->hasTwoFactor() && throw new AppException(409, 'ALREADY_ON', 'Two-step sign-in is already on.');
        $secret = Totp::secret();
        $a->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();

        return response()->json(['secret' => $secret, 'uri' => Totp::uri($secret, $a->email, (string) Settings::get('product_name') . ' Admin')]);
    }

    /** Step 2: the first code from the app switches it on. */
    public function confirmTwoFactor(Request $r): JsonResponse
    {
        $d = $r->validate(['code' => 'required|string|max:10']);
        $a = $r->user();
        filled($a->two_factor_secret) || throw new AppException(409, 'NO_SETUP', 'Start the setup first.');
        Totp::verify((string) $a->two_factor_secret, $d['code']) || throw new AppException(422, 'INVALID_CODE', 'That code is not right. Try the newest code in the app.', ['code' => ['Wrong code']]);

        $a->forceFill(['two_factor_confirmed_at' => now()])->save();
        Audit::log($r, 'admin.2fa_on', "{$a->email} turned on two-step sign-in");

        return response()->json(['admin' => $this->admin($a)]);
    }

    private function admin(SuperAdmin $a): array
    {
        return [
            'id' => $a->id, 'name' => $a->name, 'email' => $a->email,
            'two_factor' => $a->hasTwoFactor(),
            'two_factor_required' => (bool) config('platform.require_2fa'),
        ];
    }
}

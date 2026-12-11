<?php
declare(strict_types=1);

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Infrastructure\Models\{Branch, User};
use App\Modules\Identity\Application\LoginDirectory;
use App\Shared\Exceptions\AppException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Hash};

final class AuthController
{
    /**
     * Sign in with email (or username) + password. No shop code: the shop is found from the login.
     * Usernames are only unique inside one shop, so when several shops have the same username the
     * password decides; if it fits more than one, the person is asked to use their email.
     */
    public function login(Request $request, TenantContext $ctx): JsonResponse
    {
        $request->has('login') || $request->merge(['login' => $request->input('username')]); // older apps sent "username"
        $data = $request->validate(['login' => 'required|string|max:255', 'password' => 'required|string']);
        $wrong = new AppException(401, 'INVALID_CREDENTIALS', 'Wrong email or password.'); // same message for every failure: no account fishing

        $matches = [];
        try {
            foreach (LoginDirectory::candidates($data['login']) as $c) {
                $ctx->set((int) $c->tenant_id);
                $u = User::find($c->user_id);
                if ($u && $u->is_active && Hash::check($data['password'], $u->password)) {
                    $matches[] = $u;
                }
            }
            $ctx->clear();

            if (count($matches) > 1) {
                throw new AppException(409, 'USE_EMAIL', 'This username is used in more than one shop. Please sign in with your email.');
            }
            $user = $matches[0] ?? throw $wrong;

            $tenant = DB::table('tenants')->where('id', $user->tenant_id)->first(['slug', 'status']);
            $tenant->status === 'cancelled'
                && throw new AppException(402, 'SUBSCRIPTION_INACTIVE', 'This subscription is not active. Renew it to continue.');

            $ctx->set((int) $user->tenant_id);
            $user->forceFill(['last_login_at' => now()])->save();

            return response()->json([
                'token' => $user->createToken('web')->plainTextToken,
                'user' => $this->payload($user),
                'tenant' => $tenant->slug,
            ]);
        } finally {
            $ctx->clear();
        }
    }

    public function me(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $impersonated = $token && str_starts_with((string) ($token->name ?? ''), 'impersonation:');

        return response()->json(['user' => $this->payload($request->user()) + ['impersonated' => $impersonated]]);
    }

    /** Public details of the user's own shop, for printing receipts. */
    public function shop(Request $request): JsonResponse
    {
        $t = DB::table('tenants')->where('id', $request->user()->tenant_id)->first(['name', 'settings', 'currency']);
        $s = json_decode((string) $t->settings, true) ?: [];
        return response()->json(['name' => $t->name, 'phone' => $s['phone'] ?? null, 'address' => $s['address'] ?? null, 'footer' => $s['footer'] ?? null, 'currency' => $t->currency]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(null, 204);
    }

    public function payload(User $user): array
    {
        $branches = ($user->seesAllBranches()
            ? Branch::where('is_active', true)
            : $user->branches()->where('is_active', true))
            ->orderByDesc('is_main')->orderBy('name')->get(['branches.id', 'code', 'name', 'is_main']);

        return [
            'name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'role' => $user->role,
            'permissions' => $user->seesAllBranches() ? ['*'] : ($user->permissions ?? []),
            'subscription' => $this->subscription((int) $user->tenant_id),
            'shop' => (array) DB::table('tenants')->where('id', $user->tenant_id)->first(['country', 'currency', 'timezone']),
            'modules_off' => \App\Modules\Platform\Application\Settings::modulesOff(),
            'branches' => $branches,
        ];
    }

    private function subscription(int $tenantId): array
    {
        $t = DB::table('tenants')->where('id', $tenantId)->first(['status', 'trial_ends_at', 'current_period_ends_at']);
        $end = $t->status === 'trial' ? $t->trial_ends_at : $t->current_period_ends_at;
        return ['status' => $t->status, 'ends_at' => $end, 'days_left' => $end ? (int) floor(now()->diffInDays(\Illuminate\Support\Carbon::parse($end), false)) : null];
    }
}

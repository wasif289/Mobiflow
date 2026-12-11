<?php
declare(strict_types=1);

namespace App\Modules\Tenancy\Presentation;

use App\Modules\Identity\Presentation\AuthController;
use App\Modules\Tenancy\Application\RegisterShop;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class RegisterController
{
    public function __invoke(Request $request, RegisterShop $register, AuthController $auth, TenantContext $ctx): JsonResponse
    {
        \App\Modules\Platform\Application\Settings::get('signup_open')
            || throw new \App\Shared\Exceptions\AppException(403, 'SIGNUP_CLOSED', 'New sign-ups are closed right now. Please contact us.');
        // Shop name, your name, email and password. The shop code and username are made for you
        // (older apps may still send them; they are then checked as before).
        $request->merge(['email' => \App\Modules\Identity\Application\LoginDirectory::normalize($request->input('email'))]);
        $request->filled('slug') && $request->merge(['slug' => strtolower((string) $request->input('slug'))]);
        $data = $request->validate([
            'shop_name' => 'required|string|max:100',
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:150', function ($a, $v, $fail) {
                \App\Modules\Identity\Application\LoginDirectory::emailTaken($v) && $fail('This email already has an account. Sign in instead.');
            }],
            'password' => ['required', Password::min(8)],
            'slug' => ['sometimes', 'alpha_dash:ascii', 'min:3', 'max:30', 'unique:tenants,slug',
                Rule::notIn(['www', 'api', 'app', 'admin', 'billing', 'status'])],
            'username' => 'sometimes|alpha_dash:ascii|max:50',
            // where the shop is: sets its currency and time zone (both can be changed later in Shop settings)
            'country' => ['sometimes', Rule::in(array_keys(\App\Modules\Tenancy\Domain\Locales::COUNTRIES))],
            'timezone' => 'sometimes|nullable|string|max:64',
        ]);
        $loc = \App\Modules\Tenancy\Domain\Locales::forCountry($data['country'] ?? 'PK');
        $data['country'] = $loc['country'];
        $data['currency'] = $loc['currency'];
        $data['timezone'] = \App\Modules\Tenancy\Domain\Locales::validTimezone($data['timezone'] ?? null) ? $data['timezone']
            : (isset($request['country']) ? $loc['timezone'] : (config('app.shop_default_timezone') ?: $loc['timezone']));
        $data['slug'] ??= \App\Modules\Identity\Application\LoginDirectory::newSlug($data['shop_name']);
        $data['username'] ??= substr(preg_replace('/[^a-z0-9_-]/', '', strtolower(strstr($data['email'], '@', true))) ?: 'owner', 0, 50);
        $user = $register($data);

        $ctx->set((int) $user->tenant_id); // payload() reads branches, so RLS needs the context again
        try {
            return response()->json([
                'token' => $user->createToken('web')->plainTextToken,
                'user' => $auth->payload($user),
                'tenant' => $data['slug'],
            ], 201);
        } finally {
            $ctx->clear();
        }
    }
}

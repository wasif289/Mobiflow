<?php
declare(strict_types=1);

namespace App\Modules\Identity\Presentation;

use App\Modules\Identity\Application\LoginDirectory;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Platform\Application\{MailSettings, Settings};
use App\Shared\Exceptions\AppException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Log, Mail};
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class PasswordResetController
{
    private const MINUTES = 60;

    public function __construct(private readonly TenantContext $ctx) {}

    /** Always the same answer, whether or not the email has an account (nobody can fish for accounts). */
    public function send(Request $r): JsonResponse
    {
        $email = LoginDirectory::normalize($r->validate(['email' => 'required|email|max:150'])['email']);
        $answer = response()->json(['message' => 'If an account uses this email, we have sent it a link to choose a new password. Check your inbox and spam folder.']);

        $login = DB::table('user_logins as l')->join('tenants as t', 't.id', '=', 'l.tenant_id')->whereNull('t.deleted_at')
            ->where('l.email', $email)->first(['l.user_id', 'l.tenant_id']);
        if (! $login) {
            return $answer;
        }

        try {
            $this->ctx->set((int) $login->tenant_id);
            $user = User::find($login->user_id);
            if (! $user || ! $user->is_active) {
                return $answer;
            }
            if (! MailSettings::apply() && ! app()->environment('testing')) {
                Log::warning('Password reset asked but email is not set up', ['user' => $user->id]);
                return $answer;
            }

            $secret = Str::random(48);
            DB::table('user_password_resets')->upsert([[
                'user_id' => $user->id, 'tenant_id' => $user->tenant_id, 'token_hash' => hash('sha256', $secret),
                'expires_at' => now()->utc()->addMinutes(self::MINUTES),
                'created_at' => now()->utc(),
            ]], ['user_id'], ['token_hash', 'expires_at', 'created_at']);

            $product = (string) Settings::get('product_name');
            $url = rtrim((string) config('billing.frontend_url'), '/') . '/reset-password?token=' . $secret;
            $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#222;line-height:1.6">'
                . '<p>Assalam o Alaikum ' . e($user->name) . ',</p>'
                . '<p>Someone (hopefully you) asked to reset the password for your ' . e($product) . ' account.</p>'
                . '<p><a href="' . e($url) . '" style="display:inline-block;background:#2563eb;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold">Choose a new password</a></p>'
                . '<p style="color:#666">This link works once, for ' . self::MINUTES . ' minutes. If you did not ask for this, you can ignore this email; your password stays the same.</p>'
                . '<p style="color:#888;font-size:12px">' . e($product) . '</p></div>';
            Mail::html($html, fn ($m) => $m->to($email)->subject("{$product}: reset your password"));
        } catch (\Throwable $e) {
            Log::warning('Could not send a password reset email', ['error' => $e->getMessage()]);
        } finally {
            $this->ctx->clear();
        }

        return $answer;
    }

    public function reset(Request $r): JsonResponse
    {
        $d = $r->validate(['token' => 'required|string|max:100', 'password' => ['required', 'confirmed', Password::min(8)]]);
        $row = DB::table('user_password_resets')->where('token_hash', hash('sha256', $d['token']))->first();

        if (! $row || now()->utc()->greaterThan(\Illuminate\Support\Carbon::parse($row->expires_at)->utc())) {
            throw new AppException(422, 'RESET_LINK_INVALID', 'This link has expired or was already used. Ask for a new one.');
        }

        try {
            $this->ctx->set((int) $row->tenant_id);
            $user = User::findOrFail($row->user_id);
            DB::transaction(function () use ($user, $d) {
                $user->forceFill(['password' => $d['password']])->save();   // hashed by the model's cast
                $user->tokens()->delete();                                   // sign out everywhere
                DB::table('user_password_resets')->where('user_id', $user->id)->delete();
            });
        } finally {
            $this->ctx->clear();
        }

        return response()->json(['message' => 'Your password has been changed. You can sign in now.']);
    }
}

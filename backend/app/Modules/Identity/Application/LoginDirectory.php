<?php
declare(strict_types=1);

namespace App\Modules\Identity\Application;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which shop a login belongs to, read from `user_logins` (kept in sync with `users` by a database trigger).
 * Lets people sign in with email or username + password, without typing a shop code.
 */
final class LoginDirectory
{
    public static function normalize(?string $email): ?string
    {
        $e = strtolower(trim((string) $email));
        return $e === '' ? null : $e;
    }

    /** True when another user (in any shop) already signs in with this email. */
    public static function emailTaken(?string $email, ?int $exceptUserId = null): bool
    {
        $e = self::normalize($email);
        return $e !== null && DB::table('user_logins')->where('email', $e)
            ->when($exceptUserId, fn ($q, $id) => $q->where('user_id', '!=', $id))->exists();
    }

    /**
     * Users a typed login could mean: the one with that email, or everyone with that username
     * (usernames are only unique inside a shop, so there can be several; the password decides).
     * @return Collection<int, object{user_id:int, tenant_id:int}>
     */
    public static function candidates(string $login): Collection
    {
        $login = trim($login);
        $q = DB::table('user_logins as l')->join('tenants as t', 't.id', '=', 'l.tenant_id')->whereNull('t.deleted_at')
            ->select('l.user_id', 'l.tenant_id');

        return (str_contains($login, '@')
            ? $q->where('l.email', self::normalize($login))
            : $q->whereRaw('lower(l.username) = ?', [strtolower($login)])
        )->orderBy('l.user_id')->limit(20)->get();
    }

    /** The shop of the user who owns a Sanctum bearer token ("id|secret"), when the request did not say. */
    public static function tenantForToken(?string $bearer): ?int
    {
        if (! $bearer || ! str_contains($bearer, '|')) {
            return null;
        }
        $id = (int) explode('|', $bearer, 2)[0];
        $tenant = DB::table('personal_access_tokens as p')
            ->join('user_logins as l', 'l.user_id', '=', 'p.tokenable_id')
            ->where('p.id', $id)->where('p.tokenable_type', \App\Modules\Identity\Infrastructure\Models\User::class)
            ->value('l.tenant_id');

        return $tenant !== null ? (int) $tenant : null;
    }

    /** A shop code made from the shop name: "Ali Mobile Zone" -> "ali-mobile-zone" (or -2, -3… if taken). */
    public static function newSlug(string $shopName): string
    {
        $base = substr(trim(\Illuminate\Support\Str::slug($shopName), '-'), 0, 24) ?: 'shop';
        strlen($base) < 3 && $base .= '-shop';
        in_array($base, ['www', 'api', 'app', 'admin', 'billing', 'status'], true) && $base .= '-shop';
        $slug = $base;
        for ($i = 2; DB::table('tenants')->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        return $slug;
    }
}

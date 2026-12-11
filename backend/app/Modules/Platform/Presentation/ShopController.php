<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Identity\Presentation\AuthController;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Platform\Application\Audit;
use App\Shared\Exceptions\AppException;
use App\Shared\Http\ListResponse as L;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

/** One shop, seen by the super admin: people, usage, money, and what can be done to it. */
final class ShopController
{
    public function __construct(private readonly TenantContext $ctx) {}

    public function show(int $id): JsonResponse
    {
        $t = $this->tenant($id);
        $plan = $t->plan_id ? DB::table('plans')->where('id', $t->plan_id)->first() : null;
        $settings = json_decode((string) $t->settings, true) ?: [];

        // Shop tables are under row-level security: read them as that shop.
        $usage = $this->asShop($id, fn () => [
            'users' => DB::table('users')->orderByRaw("role = 'owner' desc")->orderBy('name')
                ->get(['id', 'name', 'username', 'email', 'role', 'is_active', 'last_login_at'])
                ->map(fn ($u) => (array) $u + ['last_login_at' => $u->last_login_at]),
            'branches' => DB::table('branches')->orderByDesc('is_main')->orderBy('name')->get(['id', 'code', 'name', 'phone', 'is_active', 'is_main']),
            'sales' => $this->count('sales'),
            'purchases' => $this->count('purchases'),
            'stock' => $this->count('stock_items'),
        ]);

        $invoices = DB::table('subscription_invoices as i')->join('plans as p', 'p.id', '=', 'i.plan_id')->where('i.tenant_id', $id)->orderByDesc('i.id')->limit(50)
            ->get(['i.id', 'i.invoice_no', 'i.created_at', 'i.status', 'i.period_months', 'i.amount_minor', 'i.currency', 'i.paid_at', 'p.name as plan'])
            ->map(fn ($i) => ['id' => $i->id, 'invoice_no' => $i->invoice_no, 'date' => substr((string) $i->created_at, 0, 10), 'status' => $i->status, 'months' => $i->period_months,
                'amount' => L::m($i->amount_minor), 'currency' => $i->currency, 'plan' => $i->plan, 'paid_at' => $i->paid_at]);
        $payments = DB::table('payments')->where('tenant_id', $id)->orderByDesc('id')->limit(50)
            ->get(['id', 'created_at', 'method', 'provider', 'amount_minor', 'status', 'reference', 'review_note'])
            ->map(fn ($p) => ['id' => $p->id, 'date' => substr((string) $p->created_at, 0, 16), 'method' => $p->method, 'provider' => $p->provider,
                'amount' => L::m($p->amount_minor), 'status' => $p->status, 'reference' => $p->reference, 'note' => $p->review_note]);

        return response()->json([
            'shop' => [
                'id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'status' => $t->status, 'created' => substr((string) $t->created_at, 0, 10),
                'country' => $t->country, 'currency' => $t->currency, 'timezone' => $t->timezone, 'billing_currency' => \App\Modules\Tenancy\Domain\Locales::billingCurrency($t->country),
                'trial_ends_at' => $t->trial_ends_at, 'period_ends_at' => $t->current_period_ends_at,
                'phone' => $settings['phone'] ?? null, 'address' => $settings['address'] ?? null,
                'note' => $settings['admin_note'] ?? '', 'limit_overrides' => $settings['limit_overrides'] ?? (object) [],
            ],
            'plan' => $plan ? ['id' => $plan->id, 'name' => $plan->name, 'max_users' => $plan->max_users, 'max_branches' => $plan->max_branches, 'price' => L::m($plan->price_minor)] : null,
            'usage' => [
                'users' => $usage['users']->where('is_active', true)->count(), 'branches' => $usage['branches']->where('is_active', true)->count(),
                'sales' => $usage['sales'], 'purchases' => $usage['purchases'], 'stock' => $usage['stock'],
                'last_login_at' => $usage['users']->max('last_login_at'),
            ],
            'users' => $usage['users']->values(), 'branches' => $usage['branches'],
            'invoices' => $invoices, 'payments' => $payments,
            'paid_total' => L::m((int) DB::table('payments')->where('tenant_id', $id)->where('status', 'succeeded')->sum('amount_minor')),
        ]);
    }

    /** More users or branches for one shop than its plan gives (empty = the plan's number). */
    public function limits(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['max_users' => 'nullable|integer|min:1|max:10000', 'max_branches' => 'nullable|integer|min:1|max:10000']);
        $this->tenant($id);
        $over = array_filter(['max_users' => $d['max_users'] ?? null, 'max_branches' => $d['max_branches'] ?? null], fn ($v) => $v !== null);
        $this->updateSettings($id, fn ($s) => ['limit_overrides' => $over] + $s);
        Audit::log($r, 'shop.limits', 'Set limits: ' . ($over ? json_encode($over) : 'back to the plan'), 'shop', $id, $over);

        return response()->json(['ok' => true]);
    }

    public function note(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['note' => 'nullable|string|max:2000']);
        $this->tenant($id);
        $this->updateSettings($id, fn ($s) => ['admin_note' => (string) ($d['note'] ?? '')] + $s);
        Audit::log($r, 'shop.note', 'Updated the admin note', 'shop', $id);

        return response()->json(['ok' => true]);
    }

    /**
     * "Open as this shop": a short-lived sign-in as the shop's owner, for support.
     * Written to the audit log; the shop sees a banner while it lasts.
     */
    public function impersonate(Request $r, int $id, AuthController $auth): JsonResponse
    {
        $t = $this->tenant($id);
        $hours = (int) config('platform.impersonation_hours', 2);

        [$token, $payload] = $this->asShop($id, function () use ($r, $auth, $hours) {
            $owner = User::where('is_active', true)->orderByRaw("role = 'owner' desc")->orderByRaw("role = 'admin' desc")->orderBy('id')->first()
                ?? throw new AppException(409, 'NO_OWNER', 'This shop has no active user to open as.');
            $token = $owner->createToken('impersonation:' . $r->user()->id, ['*'], now()->addHours($hours))->plainTextToken;

            return [$token, $auth->payload($owner) + ['impersonated' => true]];
        });
        Audit::log($r, 'shop.impersonate', "Opened {$t->name} as its owner ({$payload['username']})", 'shop', $id);

        return response()->json(['token' => $token, 'tenant' => $t->slug, 'user' => $payload, 'expires_in_hours' => $hours]);
    }

    /** Support: give a shop user an email to sign in with and/or a new password (e.g. an owner who is locked out). */
    public function userLogin(Request $r, int $id, int $userId): JsonResponse
    {
        $t = $this->tenant($id);
        $r->has('email') && $r->merge(['email' => \App\Modules\Identity\Application\LoginDirectory::normalize($r->input('email'))]);
        $d = $r->validate([
            'email' => ['sometimes', 'nullable', 'email', 'max:150', fn ($a, $v, $fail) => \App\Modules\Identity\Application\LoginDirectory::emailTaken($v, $userId) && $fail('This email is already used by another account.')],
            'password' => ['nullable', \Illuminate\Validation\Rules\Password::min(8)],
        ]);
        $user = $this->asShop($id, function () use ($userId, $d) {
            $u = User::findOrFail($userId);
            array_key_exists('email', $d) && $u->email = $d['email'];
            ! empty($d['password']) && $u->password = $d['password'];
            $u->save();
            ! empty($d['password']) && $u->tokens()->delete();
            return $u;
        });
        $what = implode(' and ', array_filter([array_key_exists('email', $d) ? 'email' : null, ! empty($d['password']) ? 'password' : null])) ?: 'nothing';
        Audit::log($r, 'shop.user_login', "Changed {$what} of {$user->username} in {$t->name}", 'shop', $id, ['user_id' => $userId]);

        return response()->json(['id' => $user->id, 'username' => $user->username, 'email' => $user->email]);
    }

    private function tenant(int $id): object
    {
        return DB::table('tenants')->where('id', $id)->whereNull('deleted_at')->first() ?? throw new AppException(404, 'NOT_FOUND', 'Shop not found.');
    }

    private function count(string $table): int
    {
        return \Illuminate\Support\Facades\Schema::hasTable($table) ? (int) DB::table($table)->count() : 0;
    }

    private function updateSettings(int $id, \Closure $change): void
    {
        DB::transaction(function () use ($id, $change) {
            $s = json_decode((string) DB::table('tenants')->where('id', $id)->lockForUpdate()->value('settings'), true) ?: [];
            DB::table('tenants')->where('id', $id)->update(['settings' => json_encode($change($s)), 'updated_at' => now()]);
        });
    }

    private function asShop(int $id, \Closure $fn): mixed
    {
        $this->ctx->set($id);
        try {
            return $fn();
        } finally {
            $this->ctx->clear();
        }
    }
}

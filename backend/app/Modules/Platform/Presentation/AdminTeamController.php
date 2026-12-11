<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Platform\Application\Audit;
use App\Modules\Platform\Infrastructure\SuperAdmin;
use App\Shared\Exceptions\AppException;
use App\Shared\Http\ListResponse as L;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** The people who run the platform, and the log of what each of them did. */
final class AdminTeamController
{
    public function index(Request $r): JsonResponse
    {
        return response()->json(SuperAdmin::orderBy('name')->get()->map(fn (SuperAdmin $a) => [
            'id' => $a->id, 'name' => $a->name, 'email' => $a->email, 'is_active' => $a->is_active,
            'two_factor' => $a->hasTwoFactor(), 'last_login_at' => $a->last_login_at?->toIso8601String(),
            'is_me' => $a->id === $r->user()->id,
        ]));
    }

    public function store(Request $r): JsonResponse
    {
        $d = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150|unique:super_admins,email',
            'password' => ['required', Password::min(10)->letters()->numbers()],
        ]);
        $a = SuperAdmin::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => $d['password'], 'is_active' => true]);
        Audit::log($r, 'admin.created', "Added admin {$a->email}", 'admin', $a->id);

        return response()->json(['id' => $a->id], 201);
    }

    public function setActive(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['is_active' => 'required|boolean']);
        $a = SuperAdmin::find($id) ?? throw new AppException(404, 'NOT_FOUND', 'Admin not found.');
        $a->id === $r->user()->id && throw new AppException(422, 'NOT_YOURSELF', 'You cannot switch yourself off.');

        $a->forceFill(['is_active' => $d['is_active']])->save();
        $d['is_active'] || $a->tokens()->delete(); // signed out everywhere at once
        Audit::log($r, $d['is_active'] ? 'admin.enabled' : 'admin.disabled', ($d['is_active'] ? 'Switched on ' : 'Switched off ') . $a->email, 'admin', $a->id);

        return response()->json(['ok' => true]);
    }

    /** For an admin who lost their phone: they set two-step sign-in up again at the next sign-in. */
    public function resetTwoFactor(Request $r, int $id): JsonResponse
    {
        $a = SuperAdmin::find($id) ?? throw new AppException(404, 'NOT_FOUND', 'Admin not found.');
        $a->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $a->tokens()->delete();
        Audit::log($r, 'admin.2fa_reset', "Reset two-step sign-in of {$a->email}", 'admin', $a->id);

        return response()->json(['ok' => true]);
    }

    public function audit(Request $r)
    {
        $base = DB::table('platform_audit_logs as l')->leftJoin('super_admins as a', 'a.id', '=', 'l.super_admin_id')
            ->when($r->query('action'), fn ($q, $v) => $q->where('l.action', 'like', addcslashes((string) $v, '%_\\') . '%'))
            ->when($r->query('admin_id'), fn ($q, $v) => $q->where('l.super_admin_id', (int) $v))
            ->when($r->query('shop_id'), fn ($q, $v) => $q->where('l.target_type', 'shop')->where('l.target_id', (int) $v))
            ->when($r->query('from'), fn ($q, $v) => $q->whereDate('l.created_at', '>=', $v))
            ->when($r->query('to'), fn ($q, $v) => $q->whereDate('l.created_at', '<=', $v))
            ->when(trim((string) $r->query('q')), fn ($q, $s) => $q->where('l.summary', 'ilike', L::like($s)))
            ->selectRaw('l.id, l.created_at, l.action, l.summary, l.target_type, l.target_id, l.ip, a.name as admin, a.email as admin_email');

        return L::make($base, $r, ['date' => 'l.created_at', 'action' => 'l.action', 'admin' => 'a.name'], 'date', 'count(*) c',
            fn ($x) => ['id' => $x->id, 'date' => substr((string) $x->created_at, 0, 19), 'admin' => $x->admin ?? 'System', 'action' => $x->action,
                'summary' => $x->summary, 'target' => $x->target_type ? "{$x->target_type} #{$x->target_id}" : '', 'shop_id' => $x->target_type === 'shop' ? $x->target_id : null, 'ip' => $x->ip],
            fn ($t) => ['count' => (int) $t->c], 'audit-log');
    }
}

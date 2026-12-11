<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Billing\Application\{ActivateSubscription, ConfirmGatewayPayment};
use App\Modules\Platform\Application\{Audit, Notifier};
use App\Shared\Domain\Money;
use App\Shared\Exceptions\AppException;
use App\Shared\Http\ListResponse as L;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Carbon;

final class PlatformController
{
    public function overview(): JsonResponse
    {
        $shops = fn () => DB::table('tenants')->whereNull('deleted_at');
        $by = $shops()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        // money is counted per currency: rupees (Pakistani shops) and US dollars (shops abroad) are never added together
        $paidIn = fn (string $cur) => DB::table('payments')->where('payments.status', 'succeeded')
            ->join('subscription_invoices as inv', 'inv.id', '=', 'payments.invoice_id')->where('inv.currency', $cur);
        $paid = fn () => $paidIn('PKR');
        $mrr = (int) DB::table('tenants as t')->join('plans as p', 'p.id', '=', 't.plan_id')->where('t.status', 'active')->whereNull('t.deleted_at')->where('t.country', 'PK')->sum('p.price_minor');
        $mrrUsd = (int) DB::table('tenants as t')->join('plans as p', 'p.id', '=', 't.plan_id')->where('t.status', 'active')->whereNull('t.deleted_at')->where('t.country', '!=', 'PK')->sum('p.price_usd_minor');

        // money in, month by month (last 6 months)
        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $byMonth = $paid()->where('payments.reviewed_at', '>=', $months->first())
            ->selectRaw("to_char(date_trunc('month', payments.reviewed_at), 'YYYY-MM') m, sum(payments.amount_minor) s")->groupBy('m')->pluck('s', 'm');
        $signups = $shops()->where('created_at', '>=', $months->first())
            ->selectRaw("to_char(date_trunc('month', created_at), 'YYYY-MM') m, count(*) c")->groupBy('m')->pluck('c', 'm');

        return response()->json([
            'shops' => ['total' => (int) $by->sum(), 'trial' => (int) ($by['trial'] ?? 0), 'active' => (int) ($by['active'] ?? 0),
                'past_due' => (int) ($by['past_due'] ?? 0), 'suspended' => (int) ($by['suspended'] ?? 0), 'cancelled' => (int) ($by['cancelled'] ?? 0)],
            'new_shops' => ['week' => $shops()->where('created_at', '>=', now()->subDays(7))->count(), 'month' => $shops()->where('created_at', '>=', now()->subDays(30))->count()],
            'pending_payments' => DB::table('payments')->where('status', 'pending')->where('method', 'manual')->count(),
            'open_online_payments' => DB::table('payments')->where('status', 'pending')->where('method', 'gateway')->count(),
            'revenue_this_month' => L::m((int) $paid()->where('payments.reviewed_at', '>=', now()->startOfMonth())->sum('payments.amount_minor')),
            'revenue_last_month' => L::m((int) $paid()->whereBetween('payments.reviewed_at', [now()->startOfMonth()->subMonth(), now()->startOfMonth()])->sum('payments.amount_minor')),
            'revenue_total' => L::m((int) $paid()->sum('payments.amount_minor')),
            'mrr_estimate' => L::m($mrr),
            'usd' => [
                'this_month' => L::m((int) $paidIn('USD')->where('payments.reviewed_at', '>=', now()->startOfMonth())->sum('payments.amount_minor')),
                'total' => L::m((int) $paidIn('USD')->sum('payments.amount_minor')),
                'mrr_estimate' => L::m($mrrUsd),
                'shops' => $shops()->where('country', '!=', 'PK')->count(),
            ],
            'chart' => $months->map(fn ($m) => ['month' => $m->format('M y'), 'revenue' => L::m((int) ($byMonth[$m->format('Y-m')] ?? 0)), 'signups' => (int) ($signups[$m->format('Y-m')] ?? 0)])->values(),
            'ending_soon' => $shops()->whereIn('status', ['trial', 'active'])
                ->whereRaw("(case when status = 'trial' then trial_ends_at else current_period_ends_at end) between now() and now() + interval '7 days'")
                ->orderByRaw("case when status = 'trial' then trial_ends_at else current_period_ends_at end")->limit(10)
                ->get(['id', 'name', 'status', 'trial_ends_at', 'current_period_ends_at'])
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'status' => $t->status, 'ends_at' => $t->status === 'trial' ? $t->trial_ends_at : $t->current_period_ends_at]),
            'recent_payments' => DB::table('payments as p')->join('tenants as t', 't.id', '=', 'p.tenant_id')->join('subscription_invoices as i', 'i.id', '=', 'p.invoice_id')->orderByDesc('p.id')->limit(8)
                ->get(['p.id', 'p.created_at', 't.id as shop_id', 't.name as shop', 'p.amount_minor', 'i.currency', 'p.provider', 'p.status'])
                ->map(fn ($p) => ['id' => $p->id, 'date' => substr((string) $p->created_at, 0, 16), 'shop_id' => $p->shop_id, 'shop' => $p->shop, 'amount' => L::m($p->amount_minor), 'currency' => $p->currency, 'provider' => $p->provider, 'status' => $p->status]),
        ]);
    }

    // ---------- shops ----------
    public function tenants(Request $r)
    {
        $base = DB::table('tenants as t')->leftJoin('plans as p', 'p.id', '=', 't.plan_id')->whereNull('t.deleted_at')
            ->when($r->query('status'), fn ($q, $v) => $q->where('t.status', $v))
            ->when($r->query('plan_id'), fn ($q, $v) => $q->where('t.plan_id', (int) $v))
            ->when(trim((string) $r->query('q')), fn ($q, $s) => $q->where(fn ($w) => $w->where('t.name', 'ilike', L::like($s))->orWhere('t.slug', 'ilike', L::like($s))))
            ->selectRaw('t.id, t.name, t.slug, t.status, t.country, t.plan_id, p.name as plan, t.trial_ends_at, t.current_period_ends_at, t.created_at');

        return L::make($base, $r, ['name' => 't.name', 'created' => 't.created_at', 'status' => 't.status', 'plan' => 'p.name', 'period' => 't.current_period_ends_at'], 'created',
            'count(*) c', fn ($x) => ['id' => $x->id, 'name' => $x->name, 'slug' => $x->slug, 'status' => $x->status, 'country' => $x->country, 'plan_id' => $x->plan_id, 'plan' => $x->plan,
                'trial_ends_at' => $x->trial_ends_at, 'period_ends_at' => $x->current_period_ends_at, 'created' => substr((string) $x->created_at, 0, 10)],
            fn ($t) => ['count' => (int) $t->c], 'shops');
    }

    public function setStatus(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['status' => 'required|in:active,suspended,cancelled']);
        DB::table('tenants')->where('id', $id)->whereNull('deleted_at')->update(['status' => $d['status'], 'updated_at' => now()]) || throw new AppException(404, 'NOT_FOUND', 'Shop not found.');
        Audit::log($r, 'shop.status', "Set status to {$d['status']}", 'shop', $id);
        return response()->json(['ok' => true]);
    }

    public function extend(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['days' => 'required|integer|min:1|max:365']);
        $t = DB::table('tenants')->where('id', $id)->whereNull('deleted_at')->first() ?? throw new AppException(404, 'NOT_FOUND', 'Shop not found.');
        $col = $t->status === 'trial' ? 'trial_ends_at' : 'current_period_ends_at';
        $cur = $t->{$col} ? Carbon::parse($t->{$col}) : null;
        $update = [$col => ($cur?->isFuture() ? $cur : now())->copy()->addDays((int) $d['days']), 'updated_at' => now()];
        in_array($t->status, ['past_due', 'suspended'], true) && $update['status'] = 'active';
        DB::table('tenants')->where('id', $id)->update($update);
        Audit::log($r, 'shop.extend', "Extended {$col} by {$d['days']} days", 'shop', $id);
        return response()->json(['ok' => true]);
    }

    public function setPlan(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['plan_id' => 'required|integer|exists:plans,id']);
        DB::table('tenants')->where('id', $id)->update(['plan_id' => $d['plan_id'], 'updated_at' => now()]);
        Audit::log($r, 'shop.plan', 'Changed plan to ' . DB::table('plans')->where('id', $d['plan_id'])->value('name'), 'shop', $id);
        return response()->json(['ok' => true]);
    }

    // ---------- payments ----------
    public function payments(Request $r)
    {
        $base = DB::table('payments as pay')->join('tenants as t', 't.id', '=', 'pay.tenant_id')->join('subscription_invoices as i', 'i.id', '=', 'pay.invoice_id')
            ->join('plans as p', 'p.id', '=', 'i.plan_id')
            ->when($r->query('status'), fn ($q, $v) => $q->where('pay.status', $v))
            ->when($r->query('provider'), fn ($q, $v) => $q->where('pay.provider', $v))
            ->when($r->query('from'), fn ($q, $v) => $q->whereDate('pay.created_at', '>=', $v))
            ->when($r->query('to'), fn ($q, $v) => $q->whereDate('pay.created_at', '<=', $v))
            ->when(trim((string) $r->query('q')), fn ($q, $s) => $q->where(fn ($w) => $w->where('t.name', 'ilike', L::like($s))->orWhere('i.invoice_no', 'ilike', L::like($s))->orWhere('pay.reference', 'ilike', L::like($s))))
            ->selectRaw('pay.id, pay.created_at, t.name as shop, i.invoice_no, p.name as plan, i.period_months, pay.amount_minor, i.currency, pay.method, pay.provider, pay.reference, pay.status, pay.review_note, (pay.proof_path is not null) as has_proof');

        return L::make($base, $r, ['date' => 'pay.created_at', 'shop' => 't.name', 'amount' => 'pay.amount_minor', 'status' => 'pay.status'], 'date',
            "count(*) c, coalesce(sum(amount_minor) filter (where currency = 'PKR'),0) amt, coalesce(sum(amount_minor) filter (where currency = 'USD'),0) amt_usd, count(*) filter (where status = 'pending') pend",
            fn ($x) => ['id' => $x->id, 'date' => substr((string) $x->created_at, 0, 16), 'shop' => $x->shop, 'invoice_no' => $x->invoice_no, 'plan' => $x->plan, 'months' => $x->period_months,
                'amount' => L::m($x->amount_minor), 'currency' => $x->currency, 'method' => $x->method, 'provider' => $x->provider, 'reference' => $x->reference, 'status' => $x->status, 'review_note' => $x->review_note, 'has_proof' => (bool) $x->has_proof],
            fn ($t) => ['count' => (int) $t->c, 'amount' => L::m($t->amt), 'amount_usd' => L::m($t->amt_usd), 'pending' => (int) $t->pend], 'payments');
    }

    public function approve(Request $r, int $id, ActivateSubscription $activate, Notifier $notifier): JsonResponse
    {
        $p = DB::transaction(function () use ($r, $id, $activate) {
            $p = DB::table('payments')->where('id', $id)->lockForUpdate()->first() ?? throw new AppException(404, 'NOT_FOUND', 'Payment not found.');
            ($p->status === 'pending' && $p->method === 'manual') || throw new AppException(409, 'NOT_PENDING', 'Only pending manual payments can be approved.');
            DB::table('payments')->where('id', $id)->update(['status' => 'succeeded', 'reviewed_by' => $r->user()->id, 'reviewed_at' => now(), 'updated_at' => now()]);
            $activate($p->invoice_id);
            return $p;
        });
        Audit::log($r, 'payment.approve', 'Approved a payment of ' . L::m($p->amount_minor), 'shop', (int) $p->tenant_id, ['payment_id' => $id]);
        $notifier->shopOwners((int) $p->tenant_id, 'payment received', ['Thank you! Your payment of ' . (DB::table('subscription_invoices')->where('id', $p->invoice_id)->value('currency') ?? 'PKR') . ' ' . number_format((float) L::m($p->amount_minor), 2) . ' was received and your plan is active.']);
        return response()->json(['ok' => true]);
    }

    /** "Check now" on an unfinished online payment: asks Safepay (or Stripe) what happened. */
    public function verifyPayment(Request $r, int $id, ConfirmGatewayPayment $confirm): JsonResponse
    {
        $p = DB::table('payments')->where('id', $id)->first() ?? throw new AppException(404, 'NOT_FOUND', 'Payment not found.');
        $p->method === 'gateway' || throw new AppException(409, 'NOT_ONLINE', 'Only online payments can be checked with the gateway.');
        $status = $confirm((int) $id);
        Audit::log($r, 'payment.verify', "Checked an online payment with {$p->provider}: {$status}", 'shop', (int) $p->tenant_id, ['payment_id' => $id]);
        return response()->json(['status' => $status]);
    }

    public function reject(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['reason' => 'required|string|max:300']);
        DB::table('payments')->where('id', $id)->where('status', 'pending')->where('method', 'manual')
            ->update(['status' => 'rejected', 'review_note' => $d['reason'], 'reviewed_by' => $r->user()->id, 'reviewed_at' => now(), 'updated_at' => now()])
            || throw new AppException(409, 'NOT_PENDING', 'Only pending manual payments can be rejected.');
        Audit::log($r, 'payment.reject', "Rejected a payment: {$d['reason']}", 'shop', (int) DB::table('payments')->where('id', $id)->value('tenant_id'), ['payment_id' => $id]);
        return response()->json(['ok' => true]);
    }

    public function proof(int $id)
    {
        $path = DB::table('payments')->where('id', $id)->value('proof_path');
        return ($path && Storage::exists($path)) ? Storage::response($path) : throw new AppException(404, 'NOT_FOUND', 'No proof was uploaded.');
    }

    // ---------- plans + settings ----------
    public function plans(): JsonResponse
    {
        return response()->json(DB::table('plans')->orderBy('sort_order')->get()->map(fn ($p) => [
            'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'max_users' => $p->max_users, 'max_branches' => $p->max_branches, 'currency' => $p->currency,
            'price' => L::m($p->price_minor), 'yearly_price' => $p->yearly_price_minor === null ? null : L::m($p->yearly_price_minor),
            'price_usd' => $p->price_usd_minor === null ? null : L::m($p->price_usd_minor), 'yearly_price_usd' => $p->yearly_price_usd_minor === null ? null : L::m($p->yearly_price_usd_minor), 'is_active' => (bool) $p->is_active, 'sort_order' => $p->sort_order]));
    }

    public function savePlan(Request $r, ?int $id = null): JsonResponse
    {
        $money = 'regex:/^\d+(\.\d{1,2})?$/';
        $d = $r->validate([
            'code' => [$id ? 'prohibited' : 'required', 'alpha_dash:ascii', 'max:30', 'unique:plans,code'], 'name' => 'required|string|max:60',
            'max_users' => 'nullable|integer|min:1', 'max_branches' => 'nullable|integer|min:1', 'price' => ['required', $money], 'yearly_price' => ['nullable', $money],
            'price_usd' => ['nullable', $money], 'yearly_price_usd' => ['nullable', $money],
            'is_active' => 'boolean', 'sort_order' => 'integer|min:0',
        ]);
        $row = ['name' => $d['name'], 'max_users' => $d['max_users'] ?? null, 'max_branches' => $d['max_branches'] ?? null, 'price_minor' => Money::parse($d['price'])->minor,
            'yearly_price_minor' => isset($d['yearly_price']) ? Money::parse($d['yearly_price'])->minor : null,
            'price_usd_minor' => isset($d['price_usd']) ? Money::parse($d['price_usd'])->minor : null,
            'yearly_price_usd_minor' => isset($d['yearly_price_usd']) ? Money::parse($d['yearly_price_usd'])->minor : null, 'is_active' => $d['is_active'] ?? true,
            'sort_order' => $d['sort_order'] ?? 0, 'updated_at' => now()];
        if ($id) {
            DB::table('plans')->where('id', $id)->update($row) || throw new AppException(404, 'NOT_FOUND', 'Plan not found.');
            Audit::log($r, 'plan.updated', "Changed plan {$d['name']}", 'plan', $id);
            return response()->json(['id' => $id]);
        }
        $newId = DB::table('plans')->insertGetId($row + ['code' => strtolower($d['code']), 'features' => '{}', 'currency' => 'PKR', 'created_at' => now()]);
        Audit::log($r, 'plan.created', "Added plan {$d['name']}", 'plan', $newId);
        return response()->json(['id' => $newId], 201);
    }
}

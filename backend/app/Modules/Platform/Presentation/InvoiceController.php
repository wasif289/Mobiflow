<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Billing\Application\ActivateSubscription;
use App\Modules\Platform\Application\Audit;
use App\Shared\Domain\Money;
use App\Shared\Exceptions\AppException;
use App\Shared\Http\ListResponse as L;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Every shop's subscription invoices: list, raise one by hand, cancel, or mark paid (cash, cheque...). */
final class InvoiceController
{
    public function index(Request $r)
    {
        $base = DB::table('subscription_invoices as i')->join('tenants as t', 't.id', '=', 'i.tenant_id')->join('plans as p', 'p.id', '=', 'i.plan_id')
            ->when($r->query('status'), fn ($q, $v) => $q->where('i.status', $v))
            ->when($r->query('shop_id'), fn ($q, $v) => $q->where('i.tenant_id', (int) $v))
            ->when($r->query('from'), fn ($q, $v) => $q->whereDate('i.created_at', '>=', $v))
            ->when($r->query('to'), fn ($q, $v) => $q->whereDate('i.created_at', '<=', $v))
            ->when(trim((string) $r->query('q')), fn ($q, $s) => $q->where(fn ($w) => $w->where('t.name', 'ilike', L::like($s))->orWhere('i.invoice_no', 'ilike', L::like($s))))
            ->selectRaw('i.id, i.created_at, i.invoice_no, t.id as shop_id, t.name as shop, p.name as plan, i.period_months, i.amount_minor, i.currency, i.status, i.paid_at');

        return L::make($base, $r, ['date' => 'i.created_at', 'shop' => 't.name', 'amount' => 'i.amount_minor', 'status' => 'i.status'], 'date',
            "count(*) c, coalesce(sum(amount_minor) filter (where status = 'paid'),0) paid, coalesce(sum(amount_minor) filter (where status = 'pending'),0) due",
            fn ($x) => ['id' => $x->id, 'date' => substr((string) $x->created_at, 0, 10), 'invoice_no' => $x->invoice_no, 'shop_id' => $x->shop_id, 'shop' => $x->shop,
                'plan' => $x->plan, 'months' => $x->period_months, 'amount' => L::m($x->amount_minor), 'currency' => $x->currency, 'status' => $x->status,
                'paid_at' => $x->paid_at ? substr((string) $x->paid_at, 0, 10) : null],
            fn ($t) => ['count' => (int) $t->c, 'paid' => L::m($t->paid), 'due' => L::m($t->due)], 'invoices');
    }

    /** Raise an invoice for a shop; it can then pay it online from Billing, or the admin marks it paid. */
    public function store(Request $r, int $shopId): JsonResponse
    {
        $d = $r->validate(['plan_id' => 'required|integer|exists:plans,id', 'months' => 'required|integer|min:1|max:36', 'amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/']]);
        $t = DB::table('tenants')->where('id', $shopId)->whereNull('deleted_at')->first() ?? throw new AppException(404, 'NOT_FOUND', 'Shop not found.');
        $plan = DB::table('plans')->where('id', $d['plan_id'])->first();
        $months = (int) $d['months'];
        $cur = \App\Modules\Billing\Application\PlanPrice::currencyOf((int) $t->id); // PKR for Pakistani shops, USD for the rest
        $amount = isset($d['amount']) ? Money::parse($d['amount'])->minor : (\App\Modules\Billing\Application\PlanPrice::minor($plan, $cur, $months) ?? 0);
        $amount > 0 || throw new AppException(422, 'NO_AMOUNT', 'Enter an amount: this plan has no price.', ['amount' => ['Required']]);

        $id = DB::table('subscription_invoices')->insertGetId([
            'tenant_id' => $t->id, 'plan_id' => $plan->id, 'invoice_no' => 'INV-' . now()->format('ymd') . '-' . Str::upper(Str::random(5)),
            'period_months' => $months, 'amount_minor' => $amount, 'currency' => $cur, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::log($r, 'invoice.created', "Invoice for {$t->name}: {$plan->name}, {$months} month(s), {$cur} " . L::m($amount), 'shop', (int) $t->id, ['invoice_id' => $id]);

        return response()->json(['id' => $id], 201);
    }

    public function void(Request $r, int $id): JsonResponse
    {
        $inv = DB::table('subscription_invoices')->where('id', $id)->first() ?? throw new AppException(404, 'NOT_FOUND', 'Invoice not found.');
        $inv->status === 'pending' || throw new AppException(409, 'NOT_OPEN', 'Only unpaid invoices can be cancelled.');
        DB::table('subscription_invoices')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
        DB::table('payments')->where('invoice_id', $id)->where('status', 'pending')->update(['status' => 'failed', 'review_note' => 'Invoice cancelled', 'updated_at' => now()]);
        Audit::log($r, 'invoice.void', "Cancelled invoice {$inv->invoice_no}", 'shop', (int) $inv->tenant_id, ['invoice_id' => $id]);

        return response()->json(['ok' => true]);
    }

    /** Paid outside the website (cash, cheque, bank): records it and turns the plan on. */
    public function markPaid(Request $r, int $id, ActivateSubscription $activate): JsonResponse
    {
        $d = $r->validate(['reference' => 'nullable|string|max:100', 'note' => 'nullable|string|max:300']);
        DB::transaction(function () use ($r, $id, $d, $activate) {
            $inv = DB::table('subscription_invoices')->where('id', $id)->lockForUpdate()->first() ?? throw new AppException(404, 'NOT_FOUND', 'Invoice not found.');
            $inv->status === 'pending' || throw new AppException(409, 'NOT_OPEN', 'This invoice is not open.');
            DB::table('payments')->insert(['tenant_id' => $inv->tenant_id, 'invoice_id' => $inv->id, 'method' => 'manual', 'provider' => 'offline',
                'amount_minor' => $inv->amount_minor, 'status' => 'succeeded', 'reference' => $d['reference'] ?? null, 'note' => $d['note'] ?? null,
                'reviewed_by' => $r->user()->id, 'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $activate((int) $inv->id);
            Audit::log($r, 'invoice.mark_paid', "Marked {$inv->invoice_no} paid" . (($d['reference'] ?? null) ? " (ref {$d['reference']})" : ''), 'shop', (int) $inv->tenant_id, ['invoice_id' => $id]);
        });

        return response()->json(['ok' => true]);
    }
}

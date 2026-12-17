'use client';
import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useParams, useRouter } from 'next/navigation';
import { ArrowLeft, LogIn } from 'lucide-react';
import { api } from '@/lib/api';
import { n } from '@/lib/format';
import { useSession, type User } from '@/lib/session';
import { Alert, Badge, Card, Field, Stat, btnGhost, btnPrimary, btnSm, ctl, day, fieldError, when } from '@/components/platform/ui';
import ExportBar from '@/components/ExportBar';

type D = {
  shop: { id: number; name: string; slug: string; status: string; created: string; country: string; currency: string; timezone: string; billing_currency: string; trial_ends_at: string | null; period_ends_at: string | null; phone: string | null; address: string | null; note: string; limit_overrides: { max_users?: number; max_branches?: number } };
  plan: { id: number; name: string; max_users: number | null; max_branches: number | null; price: string } | null;
  usage: { users: number; branches: number; sales: number; purchases: number; stock: number; last_login_at: string | null };
  users: { id: number; name: string; username: string; email: string | null; role: string; is_active: boolean; last_login_at: string | null }[];
  branches: { id: number; code: string; name: string; phone: string | null; is_active: boolean; is_main: boolean }[];
  invoices: { id: number; invoice_no: string; date: string; status: string; months: number; amount: string; currency: string; plan: string; paid_at: string | null }[];
  payments: { id: number; date: string; method: string; provider: string; amount: string; status: string; reference: string | null; note: string | null }[];
  paid_total: string;
};
type Plan = { id: number; name: string; price: string; yearly_price: string | null; is_active: boolean };

export default function ShopDetail() {
  const id = Number(useParams<{ id: string }>().id); const router = useRouter();
  const [d, setD] = useState<D | null>(null); const [plans, setPlans] = useState<Plan[]>([]);
  const [err, setErr] = useState<unknown>(null); const [ok, setOk] = useState<string | null>(null); const [busy, setBusy] = useState(false);
  const [note, setNote] = useState(''); const [lim, setLim] = useState({ max_users: '', max_branches: '' });
  const [inv, setInv] = useState<{ plan_id: string; months: string; amount: string } | null>(null);

  const load = useCallback(() => api<D>(`/platform/tenants/${id}`).then((r) => {
    setD(r); setNote(r.shop.note);
    setLim({ max_users: String(r.shop.limit_overrides.max_users ?? ''), max_branches: String(r.shop.limit_overrides.max_branches ?? '') });
  }).catch(setErr), [id]);
  useEffect(() => { load(); api<Plan[]>('/platform/plans').then(setPlans).catch(() => {}); }, [load]);

  async function run(fn: () => Promise<unknown>, msg: string) {
    setErr(null); setOk(null); setBusy(true);
    try { await fn(); setOk(msg); await load(); return true; } catch (e) { setErr(e); return false; } finally { setBusy(false); }
  }
  const post = (path: string, body?: object, method = 'POST') => api(`/platform${path}`, { method, body: body ? JSON.stringify(body) : undefined });

  async function openAsShop() {
    if (!d || !confirm(`Open ${d.shop.name} as its owner?\n\nYou will see exactly what they see, for up to 2 hours. This is written to the audit log and the shop sees a banner.`)) return;
    setErr(null); setBusy(true);
    try {
      const r = await api<{ tenant: string; user: User }>(`/platform/tenants/${id}/impersonate`, { method: 'POST' });
      useSession.getState().signIn('cookie', r.tenant, r.user);
      router.push('/dashboard');
    } catch (e) { setErr(e); setBusy(false); }
  }

  if (!d) return err ? <Alert error={err} /> : <p className="p-4 text-sm text-muted">Loading…</p>;
  const s = d.shop; const ends = s.status === 'trial' ? s.trial_ends_at : s.period_ends_at;
  const maxUsers = s.limit_overrides.max_users ?? d.plan?.max_users; const maxBranches = s.limit_overrides.max_branches ?? d.plan?.max_branches;

  return (
    <div className="space-y-4">
      <Link href="/platform/tenants" className="inline-flex items-center gap-1 text-sm text-muted hover:text-text"><ArrowLeft size={14} /> Shops</Link>
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0">
          <h1 className="flex flex-wrap items-center gap-2 text-xl font-bold">{s.name} <Badge status={s.status} /></h1>
          <p className="text-sm text-muted">Code <b className="text-text">{s.slug}</b> · {s.country} · sells in {s.currency} · {s.timezone} · billed in <b className="text-text">{s.billing_currency}</b> · joined {day(s.created)}{s.phone && <> · {s.phone}</>}{s.address && <> · {s.address}</>}</p>
        </div>
        <button disabled={busy} onClick={openAsShop} className={`${btnPrimary} ml-auto`}><LogIn size={15} /> Open as this shop</button>
      </div>
      <Alert error={err} ok={ok} />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Stat label="Plan" value={d.plan?.name ?? '—'} hint={d.plan ? `${n(d.plan.price)} / month` : 'No plan chosen'} />
        <Stat label={s.status === 'trial' ? 'Trial ends' : 'Paid until'} value={day(ends)} />
        <Stat label="Users" value={`${d.usage.users} / ${maxUsers ?? '∞'}`} hint={`Branches ${d.usage.branches} / ${maxBranches ?? '∞'}`} />
        <Stat label="Paid so far" value={n(d.paid_total)} tone="text-success" hint={`Last sign-in ${when(d.usage.last_login_at)}`} />
      </div>
      <p className="text-xs text-muted">Activity: {n(d.usage.sales)} sales · {n(d.usage.purchases)} purchases · {n(d.usage.stock)} items in stock</p>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="Subscription">
          <div className="space-y-3 text-sm">
            <div className="flex flex-wrap items-end gap-2">
              <Field label="Plan" className="min-w-[180px] flex-1">
                <select className={ctl} value={d.plan?.id ?? ''} disabled={busy} onChange={(e) => e.target.value && run(() => post(`/tenants/${id}/plan`, { plan_id: Number(e.target.value) }), 'Plan changed.')}>
                  {!d.plan && <option value="">No plan</option>}{plans.map((p) => <option key={p.id} value={p.id}>{p.name}{!p.is_active ? ' (hidden)' : ''}</option>)}
                </select>
              </Field>
              <button disabled={busy} className={btnGhost} onClick={() => { const v = window.prompt('Give how many extra days? (free, no payment)', '7'); if (v && Number(v) > 0) run(() => post(`/tenants/${id}/extend`, { days: Number(v) }), `Added ${v} days.`); }}>+ Days</button>
            </div>
            <div className="flex flex-wrap gap-2">
              {s.status !== 'active' && <button disabled={busy} className={btnGhost} onClick={() => confirm(`Switch ${s.name} to active?`) && run(() => post(`/tenants/${id}/status`, { status: 'active' }), 'Shop is active.')}>Make active</button>}
              {s.status !== 'suspended' && <button disabled={busy} className={btnGhost} onClick={() => confirm(`Suspend ${s.name}? They can sign in but only see the billing page.`) && run(() => post(`/tenants/${id}/status`, { status: 'suspended' }), 'Shop suspended.')}>Suspend</button>}
              {s.status !== 'cancelled' && <button disabled={busy} className={`${btnGhost} text-danger`} onClick={() => confirm(`Cancel ${s.name}'s subscription?`) && run(() => post(`/tenants/${id}/status`, { status: 'cancelled' }), 'Subscription cancelled.')}>Cancel</button>}
            </div>
          </div>
        </Card>

        <Card title="Limits for this shop only">
          <form className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end" onSubmit={(e) => { e.preventDefault(); run(() => post(`/tenants/${id}/limits`, { max_users: lim.max_users ? Number(lim.max_users) : null, max_branches: lim.max_branches ? Number(lim.max_branches) : null }, 'PUT'), 'Limits saved.'); }}>
            <Field label="Max users" hint={`Plan: ${d.plan?.max_users ?? 'unlimited'}`} error={fieldError(err, 'max_users')}><input className={ctl} type="number" min={1} value={lim.max_users} placeholder="as plan" onChange={(e) => setLim({ ...lim, max_users: e.target.value })} /></Field>
            <Field label="Max branches" hint={`Plan: ${d.plan?.max_branches ?? 'unlimited'}`} error={fieldError(err, 'max_branches')}><input className={ctl} type="number" min={1} value={lim.max_branches} placeholder="as plan" onChange={(e) => setLim({ ...lim, max_branches: e.target.value })} /></Field>
            <button disabled={busy} className={`${btnPrimary} sm:mb-5`}>Save</button>
          </form>
        </Card>
      </div>

      <Card title="Private note" actions={<button disabled={busy || note === s.note} className={btnSm} onClick={() => run(() => post(`/tenants/${id}/note`, { note }, 'PUT'), 'Note saved.')}>Save note</button>}>
        <textarea className={`${ctl} h-20 py-2`} value={note} maxLength={2000} onChange={(e) => setNote(e.target.value)} placeholder="Only admins see this. E.g. ‘Pays by cheque every January’." aria-label="Private note" />
      </Card>

      <Card title="Invoices" actions={<button className={btnSm} onClick={() => setInv(inv ? null : { plan_id: String(d.plan?.id ?? plans[0]?.id ?? ''), months: '1', amount: '' })}>{inv ? 'Close' : '+ New invoice'}</button>}>
        {inv && (
          <form className="mb-4 grid gap-3 rounded-lg border border-border bg-bg/50 p-3 sm:grid-cols-4 sm:items-end" onSubmit={async (e) => { e.preventDefault(); if (await run(() => post(`/tenants/${id}/invoices`, { plan_id: Number(inv.plan_id), months: Number(inv.months), amount: inv.amount || null }), 'Invoice raised. The shop can now pay it from its Billing page.')) setInv(null); }}>
            <Field label="Plan"><select className={ctl} value={inv.plan_id} onChange={(e) => setInv({ ...inv, plan_id: e.target.value })}>{plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
            <Field label="Months" error={fieldError(err, 'months')}><input className={ctl} type="number" min={1} max={36} value={inv.months} onChange={(e) => setInv({ ...inv, months: e.target.value })} /></Field>
            <Field label="Amount" hint="Empty = plan price" error={fieldError(err, 'amount')}><input className={ctl} inputMode="decimal" value={inv.amount} onChange={(e) => setInv({ ...inv, amount: e.target.value })} /></Field>
            <button disabled={busy} className={`${btnPrimary} sm:mb-5`}>Raise invoice</button>
          </form>)}
        {d.invoices.length === 0 ? <p className="text-sm text-muted">No invoices yet.</p> : (
          <div className="overflow-x-auto"><ExportBar className="mb-1" get={() => ({ title: 'Shop invoices', file: 'shop-invoices', info: [['Shop', s.name]], head: ['Invoice', 'Date', 'Plan', 'Months', 'Amount', 'Status'],
            rows: d.invoices.map((i) => [i.invoice_no, i.date, i.plan, i.months, `${i.currency} ${n(i.amount)}`, i.status]) })} /><table className="data-table w-full">
            <thead className="text-left text-xs text-muted"><tr><th className="py-1.5 pr-3 font-medium">Invoice</th><th className="pr-3 font-medium">Date</th><th className="pr-3 text-right font-medium">Amount</th><th className="pr-3 font-medium">Status</th><th /></tr></thead>
            <tbody>{d.invoices.map((i) => (
              <tr key={i.id} className="border-t border-border">
                <td className="py-2 pr-3"><b>{i.invoice_no}</b><div className="text-xs text-muted">{i.plan} · {i.months} mo</div></td>
                <td className="pr-3">{i.date}</td><td className="pr-3 text-right tabular-nums">{i.currency} {n(i.amount)}</td><td className="pr-3"><Badge status={i.status} /></td>
                <td className="text-right">{i.status === 'pending' && <div className="flex justify-end gap-1.5">
                  <button className={btnSm} disabled={busy} onClick={() => { const ref = window.prompt(`Mark ${i.invoice_no} paid (cash, cheque, bank). Reference (optional):`, ''); if (ref !== null) run(() => post(`/invoices/${i.id}/mark-paid`, { reference: ref || null }), 'Marked paid. The plan is on.'); }}>Mark paid</button>
                  <button className={`${btnSm} text-danger`} disabled={busy} onClick={() => confirm(`Cancel ${i.invoice_no}?`) && run(() => post(`/invoices/${i.id}/void`), 'Invoice cancelled.')}>Cancel</button></div>}</td>
              </tr>))}</tbody></table></div>)}
      </Card>

      <Card title="Payments">
        {d.payments.length === 0 ? <p className="text-sm text-muted">No payments yet.</p> : (
          <ul className="divide-y divide-border text-sm">{d.payments.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center gap-2 py-2">
              <span className="w-32 text-muted">{when(p.date)}</span><span className="capitalize">{p.provider}</span>
              {p.reference && <span className="max-w-[160px] truncate text-xs text-muted" title={p.reference}>{p.reference}</span>}
              <span className="ml-auto tabular-nums">{n(p.amount)}</span><Badge status={p.status} />
              {p.status === 'pending' && p.method === 'gateway' && <button className={btnSm} disabled={busy} onClick={() => run(() => post(`/payments/${p.id}/verify`), 'Checked with Safepay.')}>Check with Safepay</button>}
              {p.note && <span className="w-full text-xs text-muted">{p.note}</span>}
            </li>))}</ul>)}
      </Card>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title={`Users (${d.users.length})`}>
          <ul className="divide-y divide-border text-sm">{d.users.map((u) => (
            <li key={u.id} className="flex items-center gap-2 py-2"><div className="min-w-0"><b className={u.is_active ? '' : 'text-muted line-through'}>{u.name}</b><div className="truncate text-xs text-muted">{u.username}{u.email && ` · ${u.email}`}</div></div>
              <span className="ml-auto rounded bg-bg px-1.5 py-0.5 text-xs capitalize">{u.role}</span><span className="hidden w-28 text-right text-xs text-muted sm:block">{when(u.last_login_at)}</span>
              <button className={btnSm} disabled={busy} title="Set the email this person signs in with, or give a new password" onClick={() => {
                const email = window.prompt(`Sign-in email for ${u.name} (${u.username}). Leave empty for none:`, u.email ?? '');
                if (email === null) return;
                const password = window.prompt('New password (at least 8 characters). Leave empty to keep the current one:', '');
                if (password === null) return;
                run(() => post(`/tenants/${id}/users/${u.id}/login`, { email: email.trim() || null, ...(password ? { password } : {}) }, 'PUT'),
                  password ? `Saved. ${u.name} can sign in with the new password${email.trim() ? ` and ${email.trim()}` : ''}.` : 'Email saved.');
              }}>Login…</button></li>))}</ul>
        </Card>
        <Card title={`Branches (${d.branches.length})`}>
          <ul className="divide-y divide-border text-sm">{d.branches.map((b) => (
            <li key={b.id} className="flex items-center gap-2 py-2"><b className={b.is_active ? '' : 'text-muted line-through'}>{b.name}</b><span className="text-xs text-muted">{b.code}</span>
              {b.is_main && <span className="rounded bg-primary/15 px-1.5 py-0.5 text-xs text-primary">Main</span>}<span className="ml-auto text-xs text-muted">{b.phone}</span></li>))}</ul>
        </Card>
      </div>
      <p className="text-xs text-muted">Every action on this page is saved in the <Link href={`/platform/audit?shop_id=${id}`} className="text-primary hover:underline">audit log</Link>.</p>
    </div>
  );
}

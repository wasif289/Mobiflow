'use client';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { api } from '@/lib/api';
import { n } from '@/lib/format';
import { Alert, Badge, Card, Stat, day, when } from '@/components/platform/ui';

type O = {
  shops: Record<'total' | 'trial' | 'active' | 'past_due' | 'suspended' | 'cancelled', number>;
  new_shops: { week: number; month: number };
  pending_payments: number; open_online_payments: number;
  revenue_this_month: string; revenue_last_month: string; revenue_total: string; mrr_estimate: string;
  usd: { this_month: string; total: string; mrr_estimate: string; shops: number };
  chart: { month: string; revenue: string; signups: number }[];
  ending_soon: { id: number; name: string; status: string; ends_at: string }[];
  recent_payments: { id: number; date: string; shop_id: number; shop: string; amount: string; currency: string; provider: string; status: string }[];
};

export default function Overview() {
  const [o, setO] = useState<O | null>(null); const [err, setErr] = useState<unknown>(null);
  useEffect(() => { api<O>('/platform/overview').then(setO).catch(setErr); }, []);
  if (err) return <Alert error={err} />;
  if (!o) return <p className="p-4 text-sm text-muted">Loading…</p>;
  const chart = o.chart.map((c) => ({ ...c, revenue: Number(c.revenue) }));
  return (
    <div className="space-y-4">
      <h1 className="text-xl font-bold">Overview</h1>
      {o.pending_payments > 0 && (
        <Link href="/platform/payments" className="block rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm text-warning hover:underline">
          {o.pending_payments} manual payment{o.pending_payments > 1 ? 's' : ''} waiting for your approval →</Link>)}
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Stat label="Money in this month" value={n(o.revenue_this_month)} tone="text-success" hint={`Last month ${n(o.revenue_last_month)}`} />
        <Stat label="Monthly income (estimate)" value={n(o.mrr_estimate)} hint="Active shops × plan price" />
        <Stat label="Paying shops" value={o.shops.active} hint={`${o.shops.total} shops in all`} />
        <Stat label="On free trial" value={o.shops.trial} tone="text-primary" hint={`${o.new_shops.week} new this week, ${o.new_shops.month} this month`} />
        <Stat label="Past due" value={o.shops.past_due} tone={o.shops.past_due ? 'text-warning' : ''} />
        <Stat label="Suspended" value={o.shops.suspended} tone={o.shops.suspended ? 'text-danger' : ''} />
        <Stat label="Online payments in progress" value={o.open_online_payments} hint="Safepay, not finished yet" />
        <Stat label="Money in, all time" value={n(o.revenue_total)} />
      </div>
      {(o.usd.shops > 0 || Number(o.usd.total) > 0) && (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Stat label="Shops abroad" value={o.usd.shops} hint="Billed in US dollars" />
          <Stat label="USD this month" value={`$${n(o.usd.this_month)}`} tone="text-success" />
          <Stat label="USD monthly (estimate)" value={`$${n(o.usd.mrr_estimate)}`} />
          <Stat label="USD, all time" value={`$${n(o.usd.total)}`} />
        </div>)}
      <p className="text-xs text-muted">Rupee figures above are for Pakistani shops (PKR). Dollars from shops abroad are counted separately and never added to rupees.</p>
      <Card title="Money in, last 6 months">
        <div className="h-64">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={chart} margin={{ left: 8, right: 8, top: 8 }}>
              <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="var(--color-border, #e5e7eb)" />
              <XAxis dataKey="month" tickLine={false} axisLine={false} fontSize={12} />
              <YAxis tickLine={false} axisLine={false} fontSize={12} width={70} tickFormatter={(v) => Number(v).toLocaleString('en-PK')} />
              <Tooltip cursor={{ fill: 'rgba(127,127,127,0.12)' }} formatter={(v, k) => [k === 'revenue' ? n(v as number) : v, k === 'revenue' ? 'Money in' : 'New shops']} />
              <Bar dataKey="revenue" fill="var(--color-primary, #2563eb)" radius={[4, 4, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        </div>
        <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">{o.chart.map((c) => <span key={c.month}>{c.month}: <b className="text-text">{c.signups}</b> new shop{c.signups === 1 ? '' : 's'}</span>)}</div>
      </Card>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="Ending in the next 7 days">
          {o.ending_soon.length === 0 ? <p className="text-sm text-muted">Nothing ends this week.</p> : (
            <ul className="divide-y divide-border text-sm">{o.ending_soon.map((s) => (
              <li key={s.id} className="flex items-center gap-2 py-2"><Link href={`/platform/tenants/${s.id}`} className="font-medium hover:underline">{s.name}</Link><Badge status={s.status} /><span className="ml-auto text-muted">{day(s.ends_at)}</span></li>))}</ul>)}
        </Card>
        <Card title="Latest payments" actions={<Link href="/platform/payments?status=" className="text-xs text-primary hover:underline">All payments</Link>}>
          {o.recent_payments.length === 0 ? <p className="text-sm text-muted">No payments yet.</p> : (
            <ul className="divide-y divide-border text-sm">{o.recent_payments.map((p) => (
              <li key={p.id} className="flex items-center gap-2 py-2"><Link href={`/platform/tenants/${p.shop_id}`} className="font-medium hover:underline">{p.shop}</Link>
                <span className="text-xs capitalize text-muted">{p.provider}</span><span className="ml-auto tabular-nums">{p.currency === 'USD' ? '$' : ''}{n(p.amount)}</span><Badge status={p.status} /><span className="hidden w-28 text-right text-xs text-muted sm:block">{when(p.date)}</span></li>))}</ul>)}
        </Card>
      </div>
    </div>
  );
}

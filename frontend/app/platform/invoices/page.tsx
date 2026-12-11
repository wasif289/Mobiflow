'use client';
import { useState } from 'react';
import Link from 'next/link';
import DataTable, { type Col } from '@/components/DataTable';
import { api } from '@/lib/api';
import { n } from '@/lib/format';
import { Alert, Badge, btnSm } from '@/components/platform/ui';

type I = { id: number; date: string; invoice_no: string; shop_id: number; shop: string; plan: string; months: number; amount: string; currency: string; status: string; paid_at: string | null };

export default function Invoices() {
  const [reload, setReload] = useState(0); const [err, setErr] = useState<unknown>(null); const [ok, setOk] = useState<string | null>(null);
  async function run(fn: () => Promise<unknown>, msg: string) { setErr(null); setOk(null); try { await fn(); setOk(msg); setReload((x) => x + 1); } catch (e) { setErr(e); } }
  const cols: Col<I>[] = [
    { key: 'date', label: 'Date', sort: 'date' },
    { key: 'invoice_no', label: 'Invoice', cell: (r) => <div><b>{r.invoice_no}</b><div className="text-xs text-muted">{r.plan} · {r.months} month{r.months > 1 ? 's' : ''}</div></div> },
    { key: 'shop', label: 'Shop', sort: 'shop', cell: (r) => <Link href={`/platform/tenants/${r.shop_id}`} className="hover:underline">{r.shop}</Link> },
    { key: 'amount', label: 'Amount', sort: 'amount', align: 'right', cell: (r) => <b className="tabular-nums">{r.currency} {n(r.amount)}</b> },
    { key: 'status', label: 'Status', sort: 'status', cell: (r) => <div><Badge status={r.status} />{r.paid_at && <div className="text-xs text-muted">{r.paid_at}</div>}</div> },
    { key: 'x', label: '', cell: (r) => r.status === 'pending' && (
      <div className="flex gap-1.5">
        <button className={btnSm} onClick={() => { const ref = window.prompt(`Mark ${r.invoice_no} as paid (cash, cheque, bank…). This turns the plan on.\n\nReference (optional):`, ''); if (ref !== null) run(() => api(`/platform/invoices/${r.id}/mark-paid`, { method: 'POST', body: JSON.stringify({ reference: ref || null }) }), `${r.invoice_no} marked paid.`); }}>Mark paid</button>
        <button className={`${btnSm} text-danger`} onClick={() => confirm(`Cancel invoice ${r.invoice_no}?`) && run(() => api(`/platform/invoices/${r.id}/void`, { method: 'POST' }), `${r.invoice_no} cancelled.`)}>Cancel</button>
      </div>) },
  ];
  return (
    <div className="space-y-3">
      <Alert error={err} ok={ok} />
      <DataTable<I> title="Invoices" endpoint="/platform/invoices" exportName="invoices" rowKey={(r) => r.id} cols={cols} reload={reload} dates sort={{ key: 'date', dir: 'desc' }}
        searchHint="Search shop or invoice number…"
        filters={[{ name: 'status', label: 'Status', type: 'segment', options: [{ value: '', label: 'All' }, { value: 'pending', label: 'Unpaid' }, { value: 'paid', label: 'Paid' }, { value: 'cancelled', label: 'Cancelled' }] }]}
        chips={(t) => [{ label: 'Invoices', value: String(t.count) }, { label: 'Paid', value: n(t.paid), tone: 'text-success' }, { label: 'Unpaid', value: n(t.due), tone: 'text-warning' }]} />
      <p className="text-xs text-muted">To raise a new invoice, open the shop and use “New invoice”. The shop then pays it online from its Billing page.</p>
    </div>
  );
}

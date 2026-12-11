'use client';
import { useState } from 'react';
import DataTable, { type Col } from '@/components/DataTable';
import { api, openFile } from '@/lib/api';
import { n } from '@/lib/format';
import { Alert, Badge, btnSm } from '@/components/platform/ui';

type P = { id: number; date: string; shop: string; invoice_no: string; plan: string; months: number; amount: string; currency: string; method: string; provider: string; reference: string | null; status: string; review_note: string | null; has_proof: boolean };
const via: Record<string, string> = { safepay: 'Safepay (online)', stripe: 'Card (Stripe)', offline: 'Marked paid by admin', bank: 'Bank transfer', jazzcash: 'JazzCash', easypaisa: 'Easypaisa' };

export default function Payments() {
  const [reload, setReload] = useState(0); const [err, setErr] = useState<unknown>(null); const [ok, setOk] = useState<string | null>(null);
  async function run(fn: () => Promise<string>) { setErr(null); setOk(null); try { setOk(await fn()); setReload((x) => x + 1); } catch (e) { setErr(e); } }
  const verify = (r: P) => run(async () => {
    const { status } = await api<{ status: string }>(`/platform/payments/${r.id}/verify`, { method: 'POST' });
    return status === 'succeeded' ? `Safepay confirms ${r.shop} paid. The plan is on.` : status === 'failed' ? `Safepay says this payment did not go through.` : `Safepay has not finished this payment yet. Try again later.`;
  });
  const cols: Col<P>[] = [
    { key: 'date', label: 'Date', sort: 'date' }, { key: 'shop', label: 'Shop', sort: 'shop', cell: (r) => <b>{r.shop}</b> },
    { key: 'inv', label: 'Invoice', cell: (r) => <div>{r.invoice_no}<div className="text-xs text-muted">{r.plan} · {r.months} month{r.months > 1 ? 's' : ''}</div></div> },
    { key: 'amount', label: 'Amount', sort: 'amount', align: 'right', cell: (r) => <b className="tabular-nums">{r.currency === 'USD' ? '$' : ''}{n(r.amount)}</b> },
    { key: 'via', label: 'Via', cell: (r) => <div>{via[r.provider] ?? r.provider}<div className="max-w-[180px] truncate text-xs text-muted" title={r.reference ?? ''}>{r.reference ?? ''}</div></div> },
    { key: 'status', label: 'Status', sort: 'status', cell: (r) => <div><Badge status={r.status} label={r.status === 'pending' && r.method === 'gateway' ? 'in progress' : undefined} />{r.review_note && <div className="text-xs text-muted">{r.review_note}</div>}</div> },
    { key: 'x', label: '', cell: (r) => (
      <div className="flex gap-1.5">
        {r.has_proof && <button className={btnSm} onClick={() => openFile(`/platform/payments/${r.id}/proof`).catch(setErr)}>Receipt</button>}
        {r.status === 'pending' && r.method === 'gateway' && <button className={btnSm} onClick={() => verify(r)}>Check with Safepay</button>}
        {r.status === 'pending' && r.method === 'manual' && <>
          <button className={`${btnSm} border-success text-success`} onClick={() => confirm(`Approve ${n(r.amount)} from ${r.shop}? This turns their plan on.`) && run(async () => { await api(`/platform/payments/${r.id}/approve`, { method: 'POST' }); return 'Approved. The plan is on.'; })}>Approve</button>
          <button className={`${btnSm} text-danger`} onClick={() => { const reason = window.prompt('Reason for rejecting (the shop will see this)'); if (reason) run(async () => { await api(`/platform/payments/${r.id}/reject`, { method: 'POST', body: JSON.stringify({ reason }) }); return 'Rejected.'; }); }}>Reject</button></>}
      </div>) },
  ];
  return (
    <div className="space-y-3">
      <Alert error={err} ok={ok} />
      <DataTable<P> title="Payments" endpoint="/platform/payments" exportName="payments" rowKey={(r) => r.id} cols={cols} reload={reload} dates initial={{ status: '' }} sort={{ key: 'date', dir: 'desc' }}
        searchHint="Search shop, invoice or reference…"
        filters={[{ name: 'status', label: 'Status', type: 'segment', options: [{ value: '', label: 'All' }, { value: 'succeeded', label: 'Paid' }, { value: 'pending', label: 'Pending' }, { value: 'failed', label: 'Failed' }, { value: 'rejected', label: 'Rejected' }] },
          { name: 'provider', label: 'All methods', options: [{ value: '', label: '' }, { value: 'safepay', label: 'Safepay (online)' }, { value: 'stripe', label: 'Stripe (card, USD)' }, { value: 'offline', label: 'Marked paid by admin' }, { value: 'bank', label: 'Bank transfer' }, { value: 'jazzcash', label: 'JazzCash' }, { value: 'easypaisa', label: 'Easypaisa' }] }]}
        chips={(t) => [{ label: 'Payments', value: String(t.count) }, { label: 'Pending', value: String(t.pending), tone: 'text-warning' }, { label: 'PKR', value: n(t.amount), tone: 'text-success' }, ...(Number(t.amount_usd) > 0 ? [{ label: 'USD', value: `$${n(t.amount_usd)}`, tone: 'text-success' }] : [])]} />
    </div>
  );
}

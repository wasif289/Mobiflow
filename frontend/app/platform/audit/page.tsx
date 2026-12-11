'use client';
import { Suspense, useEffect, useState } from 'react';
import Link from 'next/link';
import { useSearchParams } from 'next/navigation';
import DataTable, { type Col } from '@/components/DataTable';
import { api } from '@/lib/api';

type L = { id: number; date: string; admin: string; action: string; summary: string; target: string; shop_id: number | null; ip: string | null };
type A = { id: number; name: string };

const groups = [
  { value: '', label: 'Everything' }, { value: 'shop.', label: 'Shops' }, { value: 'payment.', label: 'Payments' }, { value: 'invoice.', label: 'Invoices' },
  { value: 'plan.', label: 'Plans' }, { value: 'settings.', label: 'Settings' }, { value: 'admin.', label: 'Admins' },
];

function AuditTable() {
  const shopId = useSearchParams().get('shop_id') ?? '';
  const [admins, setAdmins] = useState<A[]>([]);
  useEffect(() => { api<A[]>('/platform/admins').then(setAdmins).catch(() => {}); }, []);
  const cols: Col<L>[] = [
    { key: 'date', label: 'When', sort: 'date', cell: (r) => <span className="whitespace-nowrap">{r.date.replace('T', ' ')}</span> },
    { key: 'admin', label: 'Admin', sort: 'admin' },
    { key: 'action', label: 'Action', sort: 'action', cell: (r) => <code className="rounded bg-bg px-1 text-xs">{r.action}</code> },
    { key: 'summary', label: 'What happened', cell: (r) => <div>{r.summary}{r.shop_id && <Link href={`/platform/tenants/${r.shop_id}`} className="ml-1 text-xs text-primary hover:underline">shop #{r.shop_id}</Link>}</div> },
    { key: 'ip', label: 'IP', cell: (r) => <span className="text-xs text-muted">{r.ip}</span> },
  ];
  return (
    <DataTable<L> title={shopId ? `Audit log · shop #${shopId}` : 'Audit log'} endpoint="/platform/audit-logs" exportName="audit-log" rowKey={(r) => r.id} cols={cols} dates
      sort={{ key: 'date', dir: 'desc' }} searchHint="Search what happened…" initial={{ shop_id: shopId }}
      filters={[{ name: 'action', label: 'Type', type: 'segment', options: groups },
        { name: 'admin_id', label: 'All admins', options: [{ value: '', label: '' }, ...admins.map((a) => ({ value: String(a.id), label: a.name }))] }]}
      chips={(t) => [{ label: 'Entries', value: String(t.count) }]} />
  );
}

export default function Audit() {
  return <Suspense><AuditTable /></Suspense>;
}

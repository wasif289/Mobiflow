'use client';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import DataTable, { type Col } from '@/components/DataTable';
import { api } from '@/lib/api';
import { Badge, day } from '@/components/platform/ui';

type T = { id: number; name: string; slug: string; status: string; country: string; plan_id: number | null; plan: string | null; trial_ends_at: string | null; period_ends_at: string | null; created: string };
type Plan = { id: number; name: string };

export default function Tenants() {
  const [plans, setPlans] = useState<Plan[]>([]);
  useEffect(() => { api<Plan[]>('/platform/plans').then(setPlans).catch(() => {}); }, []);
  const cols: Col<T>[] = [
    { key: 'name', label: 'Shop', sort: 'name', cell: (r) => <Link href={`/platform/tenants/${r.id}`} className="block hover:underline"><b>{r.name}</b><div className="text-xs text-muted">{r.slug} · {r.country}</div></Link> },
    { key: 'status', label: 'Status', sort: 'status', cell: (r) => <Badge status={r.status} /> },
    { key: 'plan', label: 'Plan', sort: 'plan', cell: (r) => r.plan ?? <span className="text-muted">No plan</span> },
    { key: 'ends', label: 'Ends', sort: 'period', cell: (r) => day(r.status === 'trial' ? r.trial_ends_at : r.period_ends_at) },
    { key: 'created', label: 'Joined', sort: 'created' },
    { key: 'x', label: '', cell: (r) => <Link href={`/platform/tenants/${r.id}`} className="text-xs font-medium text-primary hover:underline">Open →</Link> },
  ];
  return (
    <DataTable<T> title="Shops" endpoint="/platform/tenants" exportName="shops" rowKey={(r) => r.id} cols={cols} sort={{ key: 'created', dir: 'desc' }} searchHint="Search shop name or code…"
      filters={[{ name: 'status', label: 'Status', type: 'segment', options: [{ value: '', label: 'All' }, { value: 'trial', label: 'Trial' }, { value: 'active', label: 'Active' }, { value: 'past_due', label: 'Past due' }, { value: 'suspended', label: 'Suspended' }, { value: 'cancelled', label: 'Cancelled' }] },
        { name: 'plan_id', label: 'All plans', options: [{ value: '', label: '' }, ...plans.map((p) => ({ value: String(p.id), label: p.name }))] }]}
      chips={(t) => [{ label: 'Shops', value: String(t.count) }]} />
  );
}

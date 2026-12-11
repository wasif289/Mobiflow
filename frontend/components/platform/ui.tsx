'use client';
import { ApiError } from '@/lib/api';

/** Small building blocks shared by the super admin pages. */

export const ctl = 'h-9 w-full rounded-lg border border-border bg-bg px-3 text-sm outline-none focus:border-primary disabled:opacity-60';
export const btn = 'inline-flex h-9 items-center justify-center gap-1.5 rounded-lg px-4 text-sm font-semibold disabled:opacity-60';
export const btnPrimary = `${btn} bg-primary text-white hover:opacity-90`;
export const btnGhost = `${btn} border border-border hover:bg-bg`;
export const btnDanger = `${btn} bg-danger text-white hover:opacity-90`;
export const btnSm = 'inline-flex h-8 items-center rounded-lg border border-border px-3 text-xs font-medium hover:bg-bg disabled:opacity-60';

export const statusTone: Record<string, string> = {
  active: 'bg-success/15 text-success', trial: 'bg-primary/15 text-primary', past_due: 'bg-warning/15 text-warning',
  suspended: 'bg-danger/15 text-danger', cancelled: 'bg-muted/20 text-muted',
  paid: 'bg-success/15 text-success', succeeded: 'bg-success/15 text-success', pending: 'bg-warning/15 text-warning',
  rejected: 'bg-danger/15 text-danger', failed: 'bg-danger/15 text-danger',
};

export function Badge({ status, label }: { status: string; label?: string }) {
  return <span className={`inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium capitalize ${statusTone[status] ?? 'bg-muted/20 text-muted'}`}>{label ?? status.replace('_', ' ')}</span>;
}

export function Alert({ error, ok }: { error?: unknown; ok?: string | null }) {
  if (ok) return <div role="status" className="rounded-lg border border-success/40 bg-success/10 p-3 text-sm text-success">{ok}</div>;
  if (!error) return null;
  const text = error instanceof ApiError ? error.message : typeof error === 'string' ? error : 'Something went wrong. Please try again.';
  return <div role="alert" className="rounded-lg border border-danger/40 bg-danger/10 p-3 text-sm text-danger">{text}</div>;
}

export function Card({ title, actions, children, className = '' }: { title?: React.ReactNode; actions?: React.ReactNode; children: React.ReactNode; className?: string }) {
  return (
    <section className={`rounded-xl border border-border bg-card ${className}`}>
      {(title || actions) && <div className="flex flex-wrap items-center gap-2 border-b border-border px-4 py-3"><h2 className="text-sm font-bold">{title}</h2><div className="ml-auto flex flex-wrap gap-2">{actions}</div></div>}
      <div className="p-4">{children}</div>
    </section>
  );
}

export function Stat({ label, value, tone = '', hint }: { label: string; value: React.ReactNode; tone?: string; hint?: string }) {
  return (
    <div className="rounded-xl border border-border bg-card p-4">
      <div className="text-sm text-muted">{label}</div>
      <div className={`mt-1 text-2xl font-bold tabular-nums ${tone}`}>{value}</div>
      {hint && <div className="mt-0.5 text-xs text-muted">{hint}</div>}
    </div>
  );
}

export function Field({ label, hint, error, children, className = '' }: { label: string; hint?: string; error?: string; children: React.ReactNode; className?: string }) {
  return (
    <label className={`block text-xs font-medium text-muted ${className}`}>
      {label}
      <div className="mt-1">{children}</div>
      {hint && <span className="mt-0.5 block font-normal">{hint}</span>}
      {error && <span className="mt-0.5 block text-danger">{error}</span>}
    </label>
  );
}

export const fieldError = (e: unknown, name: string) => (e instanceof ApiError ? e.field(name) : undefined);

export const day = (v?: string | null) => (v ? new Date(v).toLocaleDateString('en-PK', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
export const when = (v?: string | null) => (v ? new Date(v).toLocaleString('en-PK', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—');

'use client';
import { useEffect, useState, useSyncExternalStore } from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { LayoutDashboard, Store, FileText, CreditCard, Layers, Users, ScrollText, Settings, ShieldCheck, LogOut, Menu, X } from 'lucide-react';
import { api } from '@/lib/api';
import { usePlatform } from '@/lib/platform';

const NAV = [
  ['/platform', 'Overview', LayoutDashboard],
  ['/platform/tenants', 'Shops', Store],
  ['/platform/invoices', 'Invoices', FileText],
  ['/platform/payments', 'Payments', CreditCard],
  ['/platform/plans', 'Plans', Layers],
  ['/platform/admins', 'Admins', Users],
  ['/platform/audit', 'Audit log', ScrollText],
  ['/platform/settings', 'Settings', Settings],
  ['/platform/security', 'Security', ShieldCheck],
] as const;

type Me = { admin: { name: string; email: string; two_factor: boolean; two_factor_required: boolean }; product_name: string };

export default function PlatformLayout({ children }: { children: React.ReactNode }) {
  const path = usePathname(); const router = useRouter();
  const { token, admin, signOut } = usePlatform();
  const ready = useSyncExternalStore(() => () => {}, () => true, () => false); // false only while the page is built on the server
  const [seen, setSeen] = useState<{ path: string; me: Me } | null>(null);
  const me = seen?.me ?? null;
  const [open, setOpen] = useState(false);
  const bare = path === '/platform/login';

  useEffect(() => { if (ready && !token && !bare) router.replace('/platform/login'); }, [ready, token, bare, router]);
  useEffect(() => {
    if (!ready || !token || bare) return;
    api<Me>('/platform/auth/me').then((m) => setSeen({ path, me: m })).catch(() => {});
  }, [ready, token, bare, path]);
  // Two-step sign-in is required: nothing else until it is on. Judged only on an answer fetched for this page,
  // so turning it on and moving on never bounces back.
  useEffect(() => {
    if (!token || bare || !seen || seen.path !== path) return;
    if (seen.me.admin.two_factor_required && !seen.me.admin.two_factor && path !== '/platform/security') router.replace('/platform/security');
  }, [seen, path, token, bare, router]);

  if (!ready) return null;
  if (bare) return <>{children}</>;
  if (!token) return null;

  const active = (h: string) => (h === '/platform' ? path === h : path.startsWith(h));
  const nav = (
    <nav className="flex flex-col gap-0.5">
      {NAV.map(([h, l, Icon]) => (
        <Link key={h} href={h} onClick={() => setOpen(false)} className={`flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-sm ${active(h) ? 'bg-primary text-white' : 'text-muted hover:bg-bg hover:text-text'}`}>
          <Icon size={16} /> {l}
        </Link>))}
    </nav>
  );
  const signOutBtn = (
    <button onClick={async () => { await api('/platform/auth/logout', { method: 'POST' }).catch(() => {}); signOut(); router.replace('/platform/login'); }}
      className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-danger hover:bg-danger/10"><LogOut size={16} /> Sign out</button>
  );

  return (
    <div className="app-root min-h-screen md:grid md:grid-cols-[220px_1fr]">
      <aside className="no-print hidden border-r border-border bg-sidebar p-3 md:flex md:min-h-screen md:flex-col">
        <div className="mb-4 px-3 pt-1"><b className="text-primary">{me?.product_name ?? 'MobiFlow'}</b><div className="text-xs text-muted">Super admin</div></div>
        {nav}
        <div className="mt-auto space-y-1 border-t border-border pt-3"><div className="truncate px-3 text-xs text-muted">{me?.admin.email ?? admin?.email}</div>{signOutBtn}</div>
      </aside>
      <header className="no-print flex items-center gap-2 border-b border-border bg-sidebar px-3 py-2 md:hidden">
        <button aria-label="Menu" onClick={() => setOpen(true)} className="rounded-lg p-2 hover:bg-bg"><Menu size={18} /></button>
        <b className="text-primary">{me?.product_name ?? 'MobiFlow'} admin</b>
      </header>
      {open && (
        <div className="fixed inset-0 z-50 bg-black/40 md:hidden" onClick={() => setOpen(false)}>
          <div className="h-full w-64 space-y-3 bg-sidebar p-3" onClick={(e) => e.stopPropagation()}>
            <button aria-label="Close" onClick={() => setOpen(false)} className="ml-auto block rounded-lg p-2 hover:bg-bg"><X size={18} /></button>
            {nav}{signOutBtn}
          </div>
        </div>)}
      <main className="min-w-0 p-2 md:p-3">{children}</main>
    </div>
  );
}

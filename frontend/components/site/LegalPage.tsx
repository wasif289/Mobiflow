'use client';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/api';

type Page = { slug: string; title: string; body: string; updated_at: string | null };
type Site = { product_name: string; support_email: string; support_phone: string; company_name: string; company_address: string };

/** Public Terms / Privacy / Refund page, written by the super admin in Settings → Legal pages. */
export default function LegalPage({ slug }: { slug: 'terms' | 'privacy' | 'refund' }) {
  const [p, setP] = useState<Page | null>(null); const [site, setSite] = useState<Site | null>(null); const [missing, setMissing] = useState(false);
  useEffect(() => {
    api<Page>(`/public/legal/${slug}`).then(setP).catch(() => setMissing(true));
    api<Site>('/public/site').then(setSite).catch(() => {});
  }, [slug]);
  useEffect(() => { if (p) document.title = `${p.title} · ${site?.product_name ?? 'MobiFlow'}`; }, [p, site]);

  const blocks = (p?.body ?? '').replace(/\r/g, '').split(/\n\s*\n/).map((b) => b.trim()).filter(Boolean);
  return (
    <main className="mx-auto max-w-3xl px-4 py-10">
      <Link href="/login" className="text-sm font-bold text-primary">{site?.product_name ?? 'MobiFlow'}</Link>
      {missing ? <p className="mt-8 text-muted">This page could not be loaded.</p> : !p ? <p className="mt-8 text-muted">Loading…</p> : (
        <article className="mt-6">
          <h1 className="text-2xl font-bold">{p.title}</h1>
          {p.updated_at && <p className="mt-1 text-sm text-muted">Last updated {new Date(p.updated_at).toLocaleDateString('en-PK', { day: 'numeric', month: 'long', year: 'numeric' })}</p>}
          <div className="mt-6 space-y-4 leading-relaxed">
            {blocks.length === 0 ? <p className="text-muted">This page has not been written yet.</p> : blocks.map((b, i) => b.startsWith('#')
              ? <h2 key={i} className="pt-2 text-lg font-bold">{b.replace(/^#+\s*/, '')}</h2>
              : <p key={i} className="whitespace-pre-line">{b}</p>)}
          </div>
        </article>)}
      {site && (site.company_name || site.support_email || site.support_phone) && (
        <footer className="mt-12 border-t border-border pt-4 text-sm text-muted">
          {site.company_name && <div className="font-medium text-text">{site.company_name}</div>}
          {site.company_address && <div>{site.company_address}</div>}
          <div>{[site.support_email, site.support_phone].filter(Boolean).join(' · ')}</div>
        </footer>)}
      <LegalLinks className="mt-6" />
    </main>
  );
}

export function LegalLinks({ className = '' }: { className?: string }) {
  return (
    <nav className={`flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs text-muted ${className}`}>
      <Link href="/terms" className="hover:underline">Terms</Link>
      <Link href="/privacy" className="hover:underline">Privacy</Link>
      <Link href="/refund" className="hover:underline">Refund policy</Link>
    </nav>
  );
}

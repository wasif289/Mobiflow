'use client';
import { createContext, useContext, useEffect, useState } from 'react';
import Link from 'next/link';
import { Building2, Eye, EyeOff, ScanLine, Wallet } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { LegalLinks } from '@/components/site/LegalPage';

export type PublicSite = { product_name: string; signup_open: boolean; trial_days: number; support_phone: string; support_email: string; support_whatsapp: string };
const SiteCtx = createContext<PublicSite | null>(null);
/** Website details (name, trial days, support contacts) for the sign-in and sign-up pages. Null while loading. */
export const usePublicSite = () => useContext(SiteCtx);

export const waLink = (num: string) => {
  const d = num.replace(/\D/g, '').replace(/^0/, '92');
  return d ? `https://wa.me/${d}` : '';
};

const POINTS = [
  [ScanLine, 'Every phone tracked by IMEI', 'From the day you buy it to the day you sell it.'],
  [Wallet, 'Khata that keeps itself', 'Customer and supplier balances update with every sale, purchase and payment.'],
  [Building2, 'All branches, one screen', 'Stock, sales and profit for every counter you run.'],
] as const;

/** Two-column frame for sign-in and sign-up: brand panel on the left (large screens), the form on the right. */
export default function AuthShell({ title, subtitle, children, footer }: { title: string; subtitle?: React.ReactNode; children: React.ReactNode; footer?: React.ReactNode }) {
  const [site, setSite] = useState<PublicSite | null>(null);
  useEffect(() => { api<PublicSite>('/public/site').then(setSite).catch(() => {}); }, []);
  const name = site?.product_name || 'MobiFlow';

  return (
    <SiteCtx.Provider value={site}>
      <main className="grid min-h-screen bg-bg text-text lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]" style={{ fontFamily: 'var(--font-inter), ui-sans-serif, system-ui, sans-serif' }}>
        {/* brand panel */}
        <aside className="relative hidden overflow-hidden bg-[#060a14] p-10 text-slate-300 lg:flex lg:flex-col xl:p-14">
          <div aria-hidden className="absolute -left-40 -top-40 size-[520px] rounded-full bg-[radial-gradient(closest-side,#2f6bff,transparent)] opacity-40 blur-2xl" />
          <div aria-hidden className="absolute -bottom-48 -right-32 size-[460px] rounded-full bg-[radial-gradient(closest-side,#4338ca,transparent)] opacity-40 blur-2xl" />
          <Link href="/" className="relative flex w-fit items-center gap-2.5 font-semibold text-white">
            <span className="grid size-9 place-items-center rounded-lg bg-gradient-to-br from-blue-500 to-indigo-700 text-[13px] font-black">MF</span>{name}
          </Link>
          <div className="relative my-auto max-w-md py-12">
            <h2 className="text-3xl font-bold leading-tight tracking-tight text-white xl:text-4xl">Every phone. Every rupee. Every day.</h2>
            <p className="mt-4 text-[15px] leading-relaxed text-slate-400">The shop software made for mobile phone retailers, in Pakistan and worldwide.</p>
            <ul className="mt-10 space-y-6">
              {POINTS.map(([Icon, t, d]) => (
                <li key={t} className="flex gap-4">
                  <span className="grid size-10 shrink-0 place-items-center rounded-xl border border-white/10 bg-white/5 text-blue-300"><Icon size={19} /></span>
                  <div><p className="font-medium text-white">{t}</p><p className="mt-0.5 text-sm text-slate-400">{d}</p></div>
                </li>))}
            </ul>
          </div>
          <p className="relative text-xs text-slate-500">© {new Date().getFullYear()} {name}</p>
        </aside>

        {/* form */}
        <section className="flex flex-col px-5 py-8 sm:px-10">
          <Link href="/" className="flex w-fit items-center gap-2 font-semibold lg:hidden">
            <span className="grid size-8 place-items-center rounded-lg bg-gradient-to-br from-blue-500 to-indigo-700 text-[12px] font-black text-white">MF</span>{name}
          </Link>
          <div className="mx-auto my-auto w-full max-w-[400px] py-10">
            <h1 className="text-2xl font-bold tracking-tight">{title}</h1>
            {subtitle && <p className="mt-2 text-sm text-muted">{subtitle}</p>}
            <div className="mt-8">{children}</div>
            {footer && <div className="mt-8 border-t border-border pt-6 text-center text-sm text-muted">{footer}</div>}
          </div>
          <LegalLinks />
        </section>
      </main>
    </SiteCtx.Provider>
  );
}

const ctl = 'h-11 w-full rounded-lg border bg-card px-3.5 text-[15px] text-text outline-none transition placeholder:text-muted/60 focus:border-primary focus:ring-4 focus:ring-primary/15 disabled:opacity-60';

/** One labelled input with its error under it. */
export function AuthField({ label, error, hint, right, className = '', ...input }: React.InputHTMLAttributes<HTMLInputElement> & { label: string; error?: string; hint?: string; right?: React.ReactNode }) {
  return (
    <div>
      <div className="mb-1.5 flex items-center justify-between gap-2">
        <label htmlFor={input.id ?? input.name} className="text-sm font-medium">{label}</label>{right}
      </div>
      <input id={input.id ?? input.name} {...input} aria-invalid={!!error} aria-describedby={error || hint ? `${input.name}-msg` : undefined}
        className={`${ctl} ${error ? 'border-danger' : 'border-border'} ${className}`} />
      {(error || hint) && <p id={`${input.name}-msg`} className={`mt-1.5 text-xs ${error ? 'text-danger' : 'text-muted'}`}>{error || hint}</p>}
    </div>
  );
}

/** Password input with a show/hide button. */
export function PasswordField(props: Omit<React.ComponentProps<typeof AuthField>, 'type'>) {
  const [show, setShow] = useState(false);
  return (
    <div className="relative">
      <AuthField {...props} type={show ? 'text' : 'password'} className="pr-11" />
      <button type="button" onClick={() => setShow((s) => !s)} aria-label={show ? 'Hide password' : 'Show password'}
        className="absolute right-1.5 top-[30px] grid size-9 place-items-center rounded-md text-muted hover:text-text">
        {show ? <EyeOff size={17} /> : <Eye size={17} />}
      </button>
    </div>
  );
}

export function FormError({ message }: { message?: string | null }) {
  return message ? <div role="alert" className="mb-5 rounded-lg border border-danger/30 bg-danger/10 px-3.5 py-3 text-sm text-danger">{message}</div> : null;
}

export function SubmitButton({ busy, children, busyText }: { busy: boolean; children: React.ReactNode; busyText: string }) {
  return (
    <button disabled={busy} className="flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-primary text-[15px] font-semibold text-white shadow-sm transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-60">
      {busy && <span aria-hidden className="size-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />}
      {busy ? busyText : children}
    </button>
  );
}

/** The message shown above the form: field errors show under their fields instead. */
export function formMessage(err: ApiError | null, offline: boolean): string | null {
  if (offline) return 'Could not connect. Check your internet and try again.';
  if (!err || err.problem.errors) return null;
  if (err.problem.status === 429) return 'Too many tries. Please wait a minute and try again.';
  return err.message;
}

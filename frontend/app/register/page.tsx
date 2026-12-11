'use client';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { Check } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { useSession, type User } from '@/lib/session';
import AuthShell, { AuthField, FormError, formMessage, PasswordField, SubmitButton, usePublicSite } from '@/components/auth/AuthShell';

function RegisterForm() {
  const router = useRouter();
  const signIn = useSession((s) => s.signIn);
  const site = usePublicSite();
  const [error, setError] = useState<ApiError | null>(null);
  const [busy, setBusy] = useState(false);
  const [offline, setOffline] = useState(false);
  // where the shop is: sets the currency of its sales and its time zone (changeable later in Shop settings)
  const [countries, setCountries] = useState<{ code: string; name: string; currency: string; timezone: string }[]>([]);
  const [country, setCountry] = useState('PK');
  const [browserTz] = useState(() => (typeof Intl !== 'undefined' ? Intl.DateTimeFormat().resolvedOptions().timeZone : ''));
  useEffect(() => {
    api<typeof countries>('/public/countries').then((list) => {
      setCountries(list);
      const guess = list.find((c) => c.timezone === browserTz);
      if (guess) setCountry(guess.code);
    }).catch(() => {});
  }, [browserTz]);
  const picked = countries.find((c) => c.code === country);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const body: Record<string, FormDataEntryValue> = Object.fromEntries(new FormData(e.currentTarget));
    // this computer's clock is the shop's clock when the computer is in the chosen country (matters where a country has several time zones)
    if (browserTz && countries.find((c) => c.timezone === browserTz)?.code === country) body.timezone = browserTz;
    setBusy(true); setError(null); setOffline(false);
    try {
      const r = await api<{ user: User; tenant: string }>('/auth/register', { method: 'POST', body: JSON.stringify(body) });
      signIn('cookie', r.tenant, r.user);
      router.replace('/dashboard');
    } catch (err) {
      setError(err instanceof ApiError ? err : null);
      setOffline(!(err instanceof ApiError));
    } finally { setBusy(false); }
  }

  if (site && !site.signup_open) return (
    <div className="rounded-lg border border-border bg-card p-5 text-sm leading-relaxed text-muted">
      New shops can’t sign up on their own right now. Please contact us{site.support_whatsapp ? ` on WhatsApp ${site.support_whatsapp}` : site.support_phone ? ` on ${site.support_phone}` : ''}{site.support_email ? ` or at ${site.support_email}` : ''} and we’ll set up your shop for you.
    </div>
  );

  const trial = site?.trial_days ?? 14;
  return (
    <>
      <FormError message={formMessage(error, offline)} />
      <form onSubmit={submit} className="space-y-5">
        <AuthField label="Shop name" name="shop_name" autoComplete="organization" required disabled={busy} placeholder="e.g. Ali Mobile Zone" error={error?.field('shop_name')} autoFocus />
        <div>
          <label htmlFor="country" className="mb-1.5 block text-sm font-medium">Country</label>
          <select id="country" name="country" value={country} onChange={(e) => setCountry(e.target.value)} disabled={busy}
            className="h-11 w-full rounded-lg border border-border bg-card px-3 text-[15px] text-text outline-none focus:border-primary focus:ring-4 focus:ring-primary/15">
            {(countries.length ? countries : [{ code: 'PK', name: 'Pakistan', currency: 'PKR', timezone: 'Asia/Karachi' }]).map((c) => <option key={c.code} value={c.code}>{c.name}</option>)}
          </select>
          <p className="mt-1.5 text-xs text-muted">{picked ? `Your sales will be in ${picked.currency}. You can change this later.` : 'Sets your currency and time zone.'}</p>
        </div>
        <AuthField label="Your name" name="name" autoComplete="name" required disabled={busy} error={error?.field('name')} />
        <AuthField label="Email" name="email" type="email" autoComplete="email" autoCapitalize="none" required disabled={busy} placeholder="you@example.com"
          hint="You sign in with this email." error={error?.field('email')} />
        <PasswordField label="Password" name="password" autoComplete="new-password" minLength={8} required disabled={busy} hint="At least 8 characters." error={error?.field('password')} />
        <SubmitButton busy={busy} busyText="Creating your shop…">{trial > 0 ? `Start ${trial}-day free trial` : 'Create your shop'}</SubmitButton>
        <p className="text-center text-xs leading-relaxed text-muted">
          By creating a shop you agree to our <Link href="/terms" className="underline hover:text-text">Terms</Link> and <Link href="/privacy" className="underline hover:text-text">Privacy Policy</Link>.
        </p>
      </form>
      {trial > 0 && (
        <ul className="mt-6 grid gap-2 text-sm text-muted sm:grid-cols-2">
          {['No card needed', 'Every feature included', 'Ready in a minute', 'Cancel any time'].map((x) => (
            <li key={x} className="flex items-center gap-2"><Check size={15} className="text-success" aria-hidden />{x}</li>))}
        </ul>)}
    </>
  );
}

export default function RegisterPage() {
  return (
    <AuthShell title="Create your shop" subtitle="Set up your shop in a minute. Your first branch and owner login are created for you."
      footer={<>Already have an account? <Link href="/login" className="font-semibold text-primary hover:underline">Sign in</Link></>}>
      <RegisterForm />
    </AuthShell>
  );
}

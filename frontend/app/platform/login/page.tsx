'use client';
import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { api, ApiError } from '@/lib/api';
import { usePlatform } from '@/lib/platform';

type Res = { two_factor?: true; admin?: { name: string; email: string } };

export default function PlatformLogin() {
  const router = useRouter(); const signIn = usePlatform((s) => s.signIn);
  const [err, setErr] = useState<string | null>(null); const [busy, setBusy] = useState(false);
  const [creds, setCreds] = useState<{ email: string; password: string } | null>(null);

  async function send(body: Record<string, string>) {
    setBusy(true); setErr(null);
    try {
      const r = await api<Res>('/platform/auth/login', { method: 'POST', body: JSON.stringify(body) });
      if (r.two_factor) { setCreds({ email: body.email, password: body.password }); return; }
      signIn('cookie', r.admin!); router.replace('/platform');
    } catch (x) { setErr(x instanceof ApiError ? x.message : 'Sign in failed.'); } finally { setBusy(false); }
  }

  const ctl = 'h-10 w-full rounded-lg border border-border bg-bg px-3 text-sm outline-none focus:border-primary';
  return (
    <main className="grid min-h-screen place-items-center p-4">
      {!creds ? (
        <form onSubmit={(e) => { e.preventDefault(); const f = new FormData(e.currentTarget); send({ email: String(f.get('email')), password: String(f.get('password')) }); }}
          className="w-full max-w-sm space-y-4 rounded-xl border border-border bg-card p-6">
          <h1 className="text-xl font-bold">Super admin sign in</h1>
          {err && <div role="alert" className="rounded-lg border border-danger/40 bg-danger/10 p-3 text-sm text-danger">{err}</div>}
          <label className="block text-sm">Email<input name="email" type="email" required autoComplete="username" className={ctl} /></label>
          <label className="block text-sm">Password<input name="password" type="password" required autoComplete="current-password" className={ctl} /></label>
          <button disabled={busy} className="h-10 w-full rounded-lg bg-primary text-sm font-semibold text-white disabled:opacity-60">{busy ? 'Signing in…' : 'Sign in'}</button>
        </form>
      ) : (
        <form onSubmit={(e) => { e.preventDefault(); const f = new FormData(e.currentTarget); send({ ...creds, code: String(f.get('code')) }); }}
          className="w-full max-w-sm space-y-4 rounded-xl border border-border bg-card p-6">
          <h1 className="text-xl font-bold">Enter your code</h1>
          <p className="text-sm text-muted">Open your authenticator app (Google Authenticator, Microsoft Authenticator…) and type the 6-digit code.</p>
          {err && <div role="alert" className="rounded-lg border border-danger/40 bg-danger/10 p-3 text-sm text-danger">{err}</div>}
          <input name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9 ]{6,7}" maxLength={7} required autoFocus
            className={`${ctl} text-center text-lg tracking-[0.4em]`} aria-label="6-digit code" />
          <button disabled={busy} className="h-10 w-full rounded-lg bg-primary text-sm font-semibold text-white disabled:opacity-60">{busy ? 'Checking…' : 'Sign in'}</button>
          <button type="button" onClick={() => { setCreds(null); setErr(null); }} className="w-full text-sm text-muted hover:underline">Back</button>
        </form>
      )}
    </main>
  );
}

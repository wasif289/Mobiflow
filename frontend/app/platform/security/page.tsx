'use client';
import { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import { api } from '@/lib/api';
import { Alert, Card, btnPrimary, ctl } from '@/components/platform/ui';

type Me = { admin: { email: string; two_factor: boolean; two_factor_required: boolean } };

/** Two-step sign-in: scan the QR code with an authenticator app, then type its first code. */
export default function Security() {
  const [me, setMe] = useState<Me | null>(null);
  const [setup, setSetup] = useState<{ secret: string; uri: string; qr: string } | null>(null);
  const [err, setErr] = useState<unknown>(null); const [ok, setOk] = useState<string | null>(null); const [busy, setBusy] = useState(false);

  useEffect(() => { api<Me>('/platform/auth/me').then(setMe).catch(setErr); }, []);

  async function start() {
    setErr(null); setBusy(true);
    try {
      const r = await api<{ secret: string; uri: string }>('/platform/auth/2fa/setup', { method: 'POST' });
      setSetup({ ...r, qr: await QRCode.toDataURL(r.uri, { width: 220, margin: 1 }) });
    } catch (e) { setErr(e); } finally { setBusy(false); }
  }

  async function confirm(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr(null); setBusy(true);
    try {
      const r = await api<Me>('/platform/auth/2fa/confirm', { method: 'POST', body: JSON.stringify({ code: new FormData(e.currentTarget).get('code') }) });
      setMe(r); setSetup(null); setOk('Two-step sign-in is on. From now on you sign in with your password and a code from the app.');
    } catch (x) { setErr(x); } finally { setBusy(false); }
  }

  return (
    <div className="mx-auto max-w-2xl space-y-4">
      <h1 className="text-xl font-bold">Security</h1>
      <Alert error={err} ok={ok} />
      <Card title="Two-step sign-in">
        {!me ? <p className="text-sm text-muted">Loading…</p> : me.admin.two_factor ? (
          <p className="text-sm"><span className="font-semibold text-success">On.</span> Every sign-in asks for a code from your authenticator app. Lost your phone? Another admin can reset it from Admins, or run <code className="rounded bg-bg px-1">php artisan platform:reset-2fa {me.admin.email}</code> on the server.</p>
        ) : !setup ? (
          <div className="space-y-3 text-sm">
            {me.admin.two_factor_required && <p className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-warning">Turn this on to use the admin panel. It keeps all shops safe even if your password leaks.</p>}
            <p className="text-muted">You need an authenticator app on your phone: Google Authenticator, Microsoft Authenticator or Authy (free).</p>
            <button disabled={busy} onClick={start} className={btnPrimary}>Set up two-step sign-in</button>
          </div>
        ) : (
          <form onSubmit={confirm} className="grid gap-5 text-sm sm:grid-cols-[auto_1fr]">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src={setup.qr} alt="QR code for the authenticator app" width={220} height={220} className="rounded-lg border border-border bg-white p-2" />
            <div className="space-y-3">
              <ol className="list-decimal space-y-1 pl-5 text-muted">
                <li>Open the authenticator app and choose <b className="text-text">Add account → Scan QR code</b>.</li>
                <li>Scan this code. Can’t scan? Type this key instead: <code className="break-all rounded bg-bg px-1 text-text">{setup.secret}</code></li>
                <li>Type the 6-digit code the app shows:</li>
              </ol>
              <input name="code" inputMode="numeric" autoComplete="one-time-code" maxLength={7} required className={`${ctl} max-w-[200px] text-center text-lg tracking-[0.3em]`} aria-label="6-digit code" />
              <button disabled={busy} className={btnPrimary}>{busy ? 'Checking…' : 'Turn on'}</button>
            </div>
          </form>
        )}
      </Card>
    </div>
  );
}

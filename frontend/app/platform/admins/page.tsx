'use client';
import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { Alert, Badge, Card, Field, btnPrimary, btnSm, ctl, fieldError, when } from '@/components/platform/ui';

type A = { id: number; name: string; email: string; is_active: boolean; two_factor: boolean; last_login_at: string | null; is_me: boolean };

export default function Admins() {
  const [list, setList] = useState<A[]>([]); const [err, setErr] = useState<unknown>(null); const [ok, setOk] = useState<string | null>(null); const [busy, setBusy] = useState(false);
  const load = useCallback(() => api<A[]>('/platform/admins').then(setList).catch(setErr), []);
  useEffect(() => { load(); }, [load]);
  async function run(fn: () => Promise<unknown>, msg: string) { setErr(null); setOk(null); setBusy(true); try { await fn(); setOk(msg); await load(); return true; } catch (e) { setErr(e); return false; } finally { setBusy(false); } }

  return (
    <div className="mx-auto max-w-4xl space-y-4">
      <h1 className="text-xl font-bold">Admins</h1>
      <Alert error={err} ok={ok} />
      <Card title="People who can use this panel">
        <ul className="divide-y divide-border text-sm">{list.map((a) => (
          <li key={a.id} className="flex flex-wrap items-center gap-2 py-2.5">
            <div className="min-w-0"><b>{a.name}</b>{a.is_me && <span className="ml-1 text-xs text-muted">(you)</span>}<div className="truncate text-xs text-muted">{a.email}</div></div>
            <div className="ml-auto flex flex-wrap items-center gap-2">
              <Badge status={a.is_active ? 'active' : 'cancelled'} label={a.is_active ? 'On' : 'Off'} />
              <Badge status={a.two_factor ? 'succeeded' : 'pending'} label={a.two_factor ? '2-step on' : '2-step not set'} />
              <span className="hidden w-32 text-right text-xs text-muted sm:block">{a.last_login_at ? when(a.last_login_at) : 'Never signed in'}</span>
              {!a.is_me && <>
                <button className={btnSm} disabled={busy} onClick={() => confirm(a.is_active ? `Switch off ${a.email}? They are signed out at once.` : `Switch ${a.email} back on?`) && run(() => api(`/platform/admins/${a.id}/active`, { method: 'POST', body: JSON.stringify({ is_active: !a.is_active }) }), a.is_active ? 'Switched off.' : 'Switched on.')}>{a.is_active ? 'Switch off' : 'Switch on'}</button>
                {a.two_factor && <button className={btnSm} disabled={busy} onClick={() => confirm(`Reset two-step sign-in for ${a.email}? Use this when they lost their phone. They set it up again at the next sign-in.`) && run(() => api(`/platform/admins/${a.id}/reset-2fa`, { method: 'POST' }), 'Two-step sign-in reset.')}>Reset 2-step</button>}
              </>}
            </div>
          </li>))}</ul>
      </Card>
      <Card title="Add an admin">
        <form className="grid gap-3 sm:grid-cols-3" onSubmit={async (e) => {
          e.preventDefault(); const form = e.currentTarget; const f = new FormData(form);
          if (await run(() => api('/platform/admins', { method: 'POST', body: JSON.stringify({ name: f.get('name'), email: f.get('email'), password: f.get('password') }) }), 'Admin added. Send them the password privately; they set up two-step sign-in when they first sign in.')) form.reset();
        }}>
          <Field label="Name" error={fieldError(err, 'name')}><input name="name" required className={ctl} /></Field>
          <Field label="Email" error={fieldError(err, 'email')}><input name="email" type="email" required className={ctl} /></Field>
          <Field label="Password" hint="At least 10 characters, letters and numbers" error={fieldError(err, 'password')}><input name="password" type="password" required minLength={10} autoComplete="new-password" className={ctl} /></Field>
          <div className="sm:col-span-3"><button disabled={busy} className={btnPrimary}>Add admin</button></div>
        </form>
      </Card>
    </div>
  );
}

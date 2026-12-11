'use client';
import { useState } from 'react';
import Link from 'next/link';
import { CircleCheck } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import AuthShell, { FormError, PasswordField, SubmitButton, formMessage } from '@/components/auth/AuthShell';

/** Opened from the "reset your password" email: /reset-password?token=… */
export default function ResetPassword() {
  const [error, setError] = useState<ApiError | null>(null);
  const [offline, setOffline] = useState(false);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [mismatch, setMismatch] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const password = String(f.get('password') ?? ''); const confirm = String(f.get('password_confirmation') ?? '');
    setMismatch(password !== confirm);
    if (password !== confirm) return;
    const token = new URLSearchParams(window.location.search).get('token') ?? '';
    setBusy(true); setError(null); setOffline(false);
    try {
      await api('/auth/reset-password', { method: 'POST', body: JSON.stringify({ token, password, password_confirmation: confirm }) });
      setDone(true);
    } catch (err) {
      setError(err instanceof ApiError ? err : null); setOffline(!(err instanceof ApiError));
    } finally { setBusy(false); }
  }

  return (
    <AuthShell title={done ? 'Password changed' : 'Choose a new password'} subtitle={done ? undefined : 'Pick a password you don’t use anywhere else.'}
      footer={<Link href="/login" className="font-semibold text-primary hover:underline">Back to sign in</Link>}>
      {done ? (
        <div role="status" className="space-y-5">
          <p className="flex gap-3 rounded-lg border border-success/30 bg-success/10 p-4 text-sm leading-relaxed">
            <CircleCheck size={20} className="mt-0.5 shrink-0 text-success" aria-hidden />Your password has been changed and you’ve been signed out on other devices.
          </p>
          <Link href="/login" className="flex h-11 w-full items-center justify-center rounded-lg bg-primary text-[15px] font-semibold text-white hover:brightness-110">Sign in</Link>
        </div>
      ) : (
        <>
          <FormError message={formMessage(error, offline)} />
          {error?.problem.code === 'RESET_LINK_INVALID' && <p className="-mt-2 mb-5 text-sm"><Link href="/forgot-password" className="font-semibold text-primary hover:underline">Send me a new link</Link></p>}
          <form onSubmit={submit} className="space-y-5">
            <PasswordField label="New password" name="password" autoComplete="new-password" minLength={8} required autoFocus disabled={busy} hint="At least 8 characters." error={error?.field('password')} />
            <PasswordField label="Type it again" name="password_confirmation" autoComplete="new-password" required disabled={busy} error={mismatch ? 'The two passwords don’t match.' : undefined} />
            <SubmitButton busy={busy} busyText="Saving…">Save new password</SubmitButton>
          </form>
        </>
      )}
    </AuthShell>
  );
}

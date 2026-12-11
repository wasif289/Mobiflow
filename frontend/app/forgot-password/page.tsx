'use client';
import { useState } from 'react';
import Link from 'next/link';
import { MailCheck } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import AuthShell, { AuthField, FormError, SubmitButton, formMessage, usePublicSite, waLink } from '@/components/auth/AuthShell';

function NoEmailHelp() {
  const site = usePublicSite();
  const wa = site?.support_whatsapp ? waLink(site.support_whatsapp) : '';
  return (
    <p className="mt-6 text-xs leading-relaxed text-muted">
      No email on your account (you sign in with a username)? Your shop owner can set a new password in Admin → Users.
      {wa || site?.support_email ? <> Still stuck? Contact us{wa ? <> on <a href={wa} target="_blank" rel="noreferrer" className="font-medium text-primary hover:underline">WhatsApp</a></> : ''}{site?.support_email ? <>{wa ? ' or' : ''} at <a href={`mailto:${site.support_email}`} className="font-medium text-primary hover:underline">{site.support_email}</a></> : ''}.</> : null}
    </p>
  );
}

export default function ForgotPassword() {
  const [error, setError] = useState<ApiError | null>(null);
  const [offline, setOffline] = useState(false);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<string | null>(null);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const email = String(new FormData(e.currentTarget).get('email') ?? '');
    setBusy(true); setError(null); setOffline(false);
    try {
      const r = await api<{ message: string }>('/auth/forgot-password', { method: 'POST', body: JSON.stringify({ email }) });
      setDone(r.message);
    } catch (err) {
      setError(err instanceof ApiError ? err : null); setOffline(!(err instanceof ApiError));
    } finally { setBusy(false); }
  }

  return (
    <AuthShell title="Reset your password" subtitle="Enter the email you sign in with. We’ll send you a link to choose a new password."
      footer={<>Remembered it? <Link href="/login" className="font-semibold text-primary hover:underline">Back to sign in</Link></>}>
      {done ? (
        <div role="status" className="flex gap-3 rounded-lg border border-success/30 bg-success/10 p-4 text-sm">
          <MailCheck size={20} className="mt-0.5 shrink-0 text-success" aria-hidden />
          <p className="leading-relaxed">{done} The link works for 60 minutes.</p>
        </div>
      ) : (
        <>
          <FormError message={formMessage(error, offline)} />
          <form onSubmit={submit} className="space-y-5">
            <AuthField label="Email" name="email" type="email" autoComplete="email" autoCapitalize="none" autoFocus required disabled={busy}
              placeholder="you@example.com" error={error?.field('email')} />
            <SubmitButton busy={busy} busyText="Sending…">Send reset link</SubmitButton>
          </form>
        </>
      )}
      <NoEmailHelp />
    </AuthShell>
  );
}

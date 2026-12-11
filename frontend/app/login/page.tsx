'use client';
import { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { api, ApiError } from '@/lib/api';
import { useSession, type User } from '@/lib/session';
import AuthShell, { AuthField, FormError, formMessage, PasswordField, SubmitButton } from '@/components/auth/AuthShell';

export default function LoginPage() {
  const router = useRouter();
  const signIn = useSession((s) => s.signIn);
  const [error, setError] = useState<ApiError | null>(null);
  const [busy, setBusy] = useState(false);
  const [offline, setOffline] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    setBusy(true); setError(null); setOffline(false);
    try {
      // Email (or username) + password; the server finds the shop from the login.
      const r = await api<{ user: User; tenant: string }>('/auth/login', {
        method: 'POST', body: JSON.stringify({ login: f.get('login'), password: f.get('password') }),
      });
      signIn('cookie', r.tenant, r.user);
      router.replace('/dashboard');
    } catch (err) {
      setError(err instanceof ApiError ? err : null);
      setOffline(!(err instanceof ApiError));
    } finally { setBusy(false); }
  }

  return (
    <AuthShell title="Sign in to your shop" subtitle="Welcome back. Enter your email or username to continue."
      footer={<>New to MobiFlow? <Link href="/register" className="font-semibold text-primary hover:underline">Start your free trial</Link></>}>
      <FormError message={formMessage(error, offline)} />
      <form onSubmit={submit} className="space-y-5">
        <AuthField label="Email or username" name="login" type="text" inputMode="email" autoComplete="username" autoCapitalize="none" spellCheck={false}
          autoFocus required disabled={busy} placeholder="you@example.com" error={error?.field('login')} />
        <PasswordField label="Password" name="password" autoComplete="current-password" required disabled={busy} error={error?.field('password')}
          right={<Link href="/forgot-password" className="text-xs font-medium text-primary hover:underline">Forgot password?</Link>} />
        <SubmitButton busy={busy} busyText="Signing in…">Sign in</SubmitButton>
      </form>
    </AuthShell>
  );
}

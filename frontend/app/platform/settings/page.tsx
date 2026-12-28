'use client';
import { useEffect, useState } from 'react';
import { Copy } from 'lucide-react';
import { api } from '@/lib/api';
import { Alert, Card, Field, btnGhost, btnPrimary, ctl, fieldError } from '@/components/platform/ui';

type General = { site_headline: string; site_subheadline: string; product_name: string; support_email: string; support_phone: string; support_whatsapp: string; company_name: string; company_address: string; company_ntn: string; trial_days: number; grace_days: number; signup_open: boolean; reminder_days: number[] };
type Module = { key: string; label: string; on: boolean };
type Method = { key: string; label: string; details: string; enabled: boolean };
type S = { general: General; modules: Module[]; manual_methods: Method[] };
type Pay = { provider: 'none' | 'safepay'; environment: 'sandbox' | 'production'; public_key: string; has_secret_key: boolean; secret_key_hint: string; has_webhook_secret: boolean; webhook_url: string; ready: boolean;
  usd_gateway: 'none' | 'stripe' | 'safepay'; has_stripe_secret: boolean; stripe_secret_hint: string | null; has_stripe_webhook_secret: boolean; stripe_webhook_url: string; usd_ready: boolean };
type Mail = { enabled: boolean; host: string; port: number | null; username: string; has_password: boolean; encryption: 'tls' | 'ssl' | 'none'; from_address: string; from_name: string };
type Legal = { slug: string; title: string; body: string; updated_at: string | null };

const TABS = [['payments', 'Online payments'], ['general', 'General'], ['email', 'Email'], ['legal', 'Legal pages'], ['modules', 'Parts of the product'], ['manual', 'Manual payments']] as const;
type Tab = (typeof TABS)[number][0];

export default function SettingsPage() {
  const [tab, setTab] = useState<Tab>('payments');
  const [err, setErr] = useState<unknown>(null); const [ok, setOk] = useState<string | null>(null); const [busy, setBusy] = useState(false);
  async function run(fn: () => Promise<string | void>, msg?: string) {
    setErr(null); setOk(null); setBusy(true);
    try { const m = await fn(); setOk(m || msg || 'Saved.'); } catch (e) { setErr(e); } finally { setBusy(false); }
  }
  const p = { run, busy, err };
  return (
    <div className="mx-auto max-w-4xl space-y-4">
      <h1 className="text-xl font-bold">Settings</h1>
      <div role="tablist" className="flex flex-wrap gap-1 border-b border-border">
        {TABS.map(([k, l]) => (
          <button key={k} role="tab" aria-selected={tab === k} onClick={() => { setTab(k); setErr(null); setOk(null); }}
            className={`-mb-px border-b-2 px-3 py-2 text-sm ${tab === k ? 'border-primary font-semibold text-primary' : 'border-transparent text-muted hover:text-text'}`}>{l}</button>))}
      </div>
      <Alert error={err} ok={ok} />
      {tab === 'payments' && <Payments {...p} />}
      {tab === 'general' && <GeneralTab {...p} />}
      {tab === 'email' && <Email {...p} />}
      {tab === 'legal' && <LegalTab {...p} />}
      {tab === 'modules' && <Modules {...p} />}
      {tab === 'manual' && <Manual {...p} />}
    </div>
  );
}

type P = { run: (fn: () => Promise<string | void>, msg?: string) => Promise<void>; busy: boolean; err: unknown };
const json = (method: string, body: unknown) => ({ method, body: JSON.stringify(body) });

function Payments({ run, busy, err }: P) {
  const [s, setS] = useState<Pay | null>(null); const [secret, setSecret] = useState(''); const [hook, setHook] = useState('');
  const [sSecret, setSSecret] = useState(''); const [sHook, setSHook] = useState('');
  useEffect(() => { api<Pay>('/platform/payment-settings').then(setS).catch(() => {}); }, []);
  if (!s) return <p className="text-sm text-muted">Loading…</p>;
  const save = () => run(async () => {
    const r = await api<Pay>('/platform/payment-settings', json('PUT', { provider: s.provider, environment: s.environment, public_key: s.public_key, secret_key: secret || null, webhook_secret: hook || null,
      usd_gateway: s.usd_gateway, stripe_secret: sSecret || null, stripe_webhook_secret: sHook || null }));
    setS(r); setSecret(''); setHook(''); setSSecret(''); setSHook('');
    return r.ready && r.provider === 'safepay' ? 'Saved. Shops can now pay online with Safepay.' : 'Saved.';
  });
  return (
    <div className="space-y-4">
      <Card title="Safepay" actions={<span className={`rounded-full px-2 py-0.5 text-xs font-medium ${s.provider === 'safepay' && s.ready ? 'bg-success/15 text-success' : 'bg-muted/20 text-muted'}`}>{s.provider === 'safepay' && s.ready ? `On · ${s.environment === 'production' ? 'Live' : 'Sandbox (test)'}` : 'Off'}</span>}>
        <p className="mb-4 text-sm text-muted">With Safepay, shops pay their subscription online by <b className="text-text">debit/credit card, JazzCash, Easypaisa or bank account</b>. Their plan switches on by itself as soon as Safepay confirms the payment, with no approval from you.</p>
        <form className="grid gap-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save(); }}>
          <Field label="Online payments">
            <select className={ctl} value={s.provider} onChange={(e) => setS({ ...s, provider: e.target.value as Pay['provider'] })}><option value="safepay">On, with Safepay</option><option value="none">Off</option></select>
          </Field>
          <Field label="Environment" hint="Sandbox = test money, for trying it out. Live = real money.">
            <select className={ctl} value={s.environment} onChange={(e) => setS({ ...s, environment: e.target.value as Pay['environment'] })}><option value="sandbox">Sandbox (test)</option><option value="production">Live</option></select>
          </Field>
          <Field label="Public key (API key)" className="sm:col-span-2" error={fieldError(err, 'public_key')}>
            <input className={`${ctl} font-mono`} value={s.public_key ?? ''} onChange={(e) => setS({ ...s, public_key: e.target.value.trim() })} placeholder="sec_…" autoComplete="off" />
          </Field>
          <Field label="Secret key" hint={s.has_secret_key ? `Saved (${s.secret_key_hint}). Leave empty to keep it.` : 'From the Safepay dashboard → Developers → API.'} error={fieldError(err, 'secret_key')}>
            <input className={`${ctl} font-mono`} type="password" value={secret} onChange={(e) => setSecret(e.target.value.trim())} placeholder={s.has_secret_key ? '••••••••' : ''} autoComplete="new-password" />
          </Field>
          <Field label="Webhook shared secret" hint={s.has_webhook_secret ? 'Saved. Leave empty to keep it.' : 'From Safepay → Developers → Endpoints, after adding the URL below.'} error={fieldError(err, 'webhook_secret')}>
            <input className={`${ctl} font-mono`} type="password" value={hook} onChange={(e) => setHook(e.target.value.trim())} placeholder={s.has_webhook_secret ? '••••••••' : ''} autoComplete="new-password" />
          </Field>
          <div className="flex flex-wrap gap-2 sm:col-span-2">
            <button disabled={busy} className={btnPrimary}>Save</button>
            <button type="button" disabled={busy || !s.ready} className={btnGhost} onClick={() => run(async () => (await api<{ message: string }>('/platform/payment-settings/test', { method: 'POST' })).message)}>Test the keys</button>
          </div>
        </form>
      </Card>
      <Card title="Webhook URL: paste this in Safepay">
        <div className="flex gap-2"><input readOnly className={`${ctl} font-mono text-xs`} value={s.webhook_url} onFocus={(e) => e.target.select()} aria-label="Webhook URL" />
          <button type="button" className={btnGhost} onClick={() => navigator.clipboard?.writeText(s.webhook_url)}><Copy size={14} /> Copy</button></div>
        <ol className="mt-3 list-decimal space-y-1 pl-5 text-sm text-muted">
          <li>Sign in at <b className="text-text">getsafepay.com</b> (for testing: sandbox.api.getsafepay.com).</li>
          <li>Developers → API: copy the <b className="text-text">public key</b> and <b className="text-text">secret key</b> into the boxes above.</li>
          <li>Developers → Endpoints: add the URL above, then copy its <b className="text-text">shared secret</b> into “Webhook shared secret”.</li>
          <li>Save, then press “Test the keys”. Try one payment in Sandbox before switching to Live.</li>
        </ol>
        <p className="mt-2 text-xs text-muted">The URL must be reachable from the internet (https). If the webhook ever fails, the payment is still checked when the shop returns, every 10 minutes, and from Payments → “Check with Safepay”.</p>
      </Card>
      <Card title="Shops outside Pakistan (US dollars)" actions={<span className={`rounded-full px-2 py-0.5 text-xs font-medium ${s.usd_ready ? 'bg-success/15 text-success' : 'bg-muted/20 text-muted'}`}>{s.usd_ready ? `On · ${s.usd_gateway === 'stripe' ? 'Stripe' : 'Safepay'}` : 'Off'}</span>}>
        <p className="mb-4 text-sm text-muted">Shops in other countries see the <b className="text-text">USD prices</b> from the Plans page and pay by card. Choose how dollars are collected. Until this is on, those shops are asked to contact you.</p>
        <form className="grid gap-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save(); }}>
          <Field label="Collect US dollars with" className="sm:col-span-2">
            <select className={ctl} value={s.usd_gateway} onChange={(e) => setS({ ...s, usd_gateway: e.target.value as Pay['usd_gateway'] })}>
              <option value="none">Off (shops abroad contact you)</option>
              <option value="stripe">Stripe</option>
              <option value="safepay">Safepay (only if your Safepay account accepts USD)</option>
            </select>
          </Field>
          {s.usd_gateway === 'stripe' && <>
            <Field label="Stripe secret key" hint={s.has_stripe_secret ? `Saved (${s.stripe_secret_hint}). Leave empty to keep it.` : 'Stripe dashboard → Developers → API keys (sk_live_… or sk_test_…).'} error={fieldError(err, 'stripe_secret')}>
              <input className={`${ctl} font-mono`} type="password" value={sSecret} onChange={(e) => setSSecret(e.target.value.trim())} placeholder={s.has_stripe_secret ? '••••••••' : 'sk_…'} autoComplete="new-password" />
            </Field>
            <Field label="Stripe webhook signing secret" hint={s.has_stripe_webhook_secret ? 'Saved. Leave empty to keep it.' : 'After adding the URL below in Stripe → Webhooks (event: checkout.session.completed).'} error={fieldError(err, 'stripe_webhook_secret')}>
              <input className={`${ctl} font-mono`} type="password" value={sHook} onChange={(e) => setSHook(e.target.value.trim())} placeholder={s.has_stripe_webhook_secret ? '••••••••' : 'whsec_…'} autoComplete="new-password" />
            </Field>
            <Field label="Stripe webhook URL" className="sm:col-span-2"><input readOnly className={`${ctl} font-mono text-xs`} value={s.stripe_webhook_url} onFocus={(e) => e.target.select()} /></Field>
          </>}
          {s.usd_gateway === 'safepay' && <p className="text-sm text-muted sm:col-span-2">Uses the Safepay keys above. Ask Safepay to confirm your account can charge in USD before switching this on.</p>}
          <div className="flex flex-wrap gap-2 sm:col-span-2">
            <button disabled={busy} className={btnPrimary}>Save</button>
            {s.usd_gateway === 'stripe' && <button type="button" disabled={busy || !s.usd_ready} className={btnGhost} onClick={() => run(async () => (await api<{ message: string }>('/platform/payment-settings/test', { method: 'POST', body: JSON.stringify({ gateway: 'stripe' }) })).message)}>Test the key</button>}
          </div>
        </form>
      </Card>
    </div>
  );
}

function GeneralTab({ run, busy, err }: P) {
  const [g, setG] = useState<General | null>(null);
  useEffect(() => { api<S>('/platform/settings').then((r) => setG(r.general)).catch(() => {}); }, []);
  if (!g) return <p className="text-sm text-muted">Loading…</p>;
  const t = (k: keyof General) => ({ value: String(g[k] ?? ''), onChange: (e: React.ChangeEvent<HTMLInputElement>) => setG({ ...g, [k]: e.target.value }) });
  const fe = (k: string) => fieldError(err, `general.${k}`);
  return (
    <form onSubmit={(e) => { e.preventDefault(); run(async () => { const r = await api<S>('/platform/settings', json('PUT', { general: g })); setG(r.general); }, 'Saved.'); }} className="space-y-4">
      <Card title="Product and support">
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Product name" error={fe('product_name')}><input className={ctl} required {...t('product_name')} /></Field>
          <Field label="Support email" error={fe('support_email')}><input className={ctl} type="email" {...t('support_email')} /></Field>
          <Field label="Support phone" error={fe('support_phone')}><input className={ctl} {...t('support_phone')} /></Field>
          <Field label="Support WhatsApp" hint="Shown to shops on the billing page" error={fe('support_whatsapp')}><input className={ctl} {...t('support_whatsapp')} placeholder="03xx-xxxxxxx" /></Field>
        </div>
      </Card>
      <Card title="Website (landing page)" actions={<a href="/" target="_blank" rel="noreferrer" className="text-xs text-primary hover:underline">View website ↗</a>}>
        <div className="grid gap-3">
          <Field label="Main heading" hint="Leave empty for: “Run your mobile shop by IMEI, not by guesswork”" error={fe('site_headline')}><input className={ctl} maxLength={120} {...t('site_headline')} /></Field>
          <Field label="Text under the heading" hint="Also used by Google and when the link is shared on WhatsApp. Leave empty for the built-in text." error={fe('site_subheadline')}>
            <textarea className={`${ctl} h-20 py-2`} maxLength={300} value={g.site_subheadline ?? ''} onChange={(e) => setG({ ...g, site_subheadline: e.target.value })} /></Field>
          <p className="text-xs text-muted">Plans and prices on the website come from the Plans page. The WhatsApp button uses “Support WhatsApp” above.</p>
        </div>
      </Card>
      <Card title="Your company (on invoices and receipts)">
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Company name"><input className={ctl} {...t('company_name')} /></Field>
          <Field label="NTN"><input className={ctl} {...t('company_ntn')} /></Field>
          <Field label="Address" className="sm:col-span-2"><input className={ctl} {...t('company_address')} /></Field>
        </div>
      </Card>
      <Card title="Sign-ups and trials">
        <div className="grid gap-3 sm:grid-cols-3">
          <Field label="Free trial (days)" error={fe('trial_days')}><input className={ctl} type="number" min={0} max={90} value={g.trial_days} onChange={(e) => setG({ ...g, trial_days: Number(e.target.value) })} /></Field>
          <Field label="Grace after due date (days)" hint="Then the shop is suspended" error={fe('grace_days')}><input className={ctl} type="number" min={0} max={30} value={g.grace_days} onChange={(e) => setG({ ...g, grace_days: Number(e.target.value) })} /></Field>
          <Field label="Reminder emails (days before)" hint="Comma separated, e.g. 7, 3, 1">
            <input className={ctl} value={g.reminder_days.join(', ')} onChange={(e) => setG({ ...g, reminder_days: e.target.value.split(',').map((x) => parseInt(x, 10)).filter((x) => x > 0) })} /></Field>
          <label className="flex items-center gap-2 text-sm sm:col-span-3"><input type="checkbox" checked={g.signup_open} onChange={(e) => setG({ ...g, signup_open: e.target.checked })} /> New shops can sign up on their own</label>
        </div>
      </Card>
      <button disabled={busy} className={btnPrimary}>Save</button>
    </form>
  );
}

function Email({ run, busy, err }: P) {
  const [m, setM] = useState<Mail | null>(null); const [pw, setPw] = useState('');
  useEffect(() => { api<Mail>('/platform/mail-settings').then(setM).catch(() => {}); }, []);
  if (!m) return <p className="text-sm text-muted">Loading…</p>;
  const t = (k: keyof Mail) => ({ value: String(m[k] ?? ''), onChange: (e: React.ChangeEvent<HTMLInputElement>) => setM({ ...m, [k]: e.target.value }) });
  return (
    <Card title="Email (SMTP)">
      <p className="mb-4 text-sm text-muted">Used for payment receipts and “your plan ends soon” reminders to shop owners. Gmail works: use smtp.gmail.com, port 587, TLS and an <b className="text-text">App password</b>.</p>
      <form className="grid gap-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); run(async () => { const r = await api<Mail>('/platform/mail-settings', json('PUT', { ...m, port: m.port ? Number(m.port) : null, password: pw || null })); setM(r); setPw(''); }, 'Saved.'); }}>
        <label className="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" checked={m.enabled} onChange={(e) => setM({ ...m, enabled: e.target.checked })} /> Send emails</label>
        <Field label="Server (host)" error={fieldError(err, 'host')}><input className={ctl} {...t('host')} placeholder="smtp.gmail.com" /></Field>
        <div className="grid grid-cols-2 gap-3">
          <Field label="Port" error={fieldError(err, 'port')}><input className={ctl} type="number" {...t('port')} placeholder="587" /></Field>
          <Field label="Security"><select className={ctl} value={m.encryption} onChange={(e) => setM({ ...m, encryption: e.target.value as Mail['encryption'] })}><option value="tls">TLS</option><option value="ssl">SSL</option><option value="none">None</option></select></Field>
        </div>
        <Field label="Username"><input className={ctl} {...t('username')} autoComplete="off" /></Field>
        <Field label="Password" hint={m.has_password ? 'Saved. Leave empty to keep it.' : undefined}><input className={ctl} type="password" value={pw} onChange={(e) => setPw(e.target.value)} autoComplete="new-password" /></Field>
        <Field label="From address" error={fieldError(err, 'from_address')}><input className={ctl} type="email" {...t('from_address')} /></Field>
        <Field label="From name"><input className={ctl} {...t('from_name')} /></Field>
        <div className="flex flex-wrap gap-2 sm:col-span-2">
          <button disabled={busy} className={btnPrimary}>Save</button>
          <button type="button" disabled={busy} className={btnGhost} onClick={() => run(async () => (await api<{ message: string }>('/platform/mail-settings/test', { method: 'POST' })).message)}>Send me a test email</button>
        </div>
      </form>
    </Card>
  );
}

function LegalTab({ run, busy, err }: P) {
  const [pages, setPages] = useState<Legal[]>([]); const [cur, setCur] = useState(0);
  useEffect(() => { api<Legal[]>('/platform/legal').then(setPages).catch(() => {}); }, []);
  const pg = pages[cur];
  if (!pg) return <p className="text-sm text-muted">Loading…</p>;
  const upd = (x: Partial<Legal>) => setPages(pages.map((q, i) => (i === cur ? { ...q, ...x } : q)));
  return (
    <Card title="Legal pages" actions={<a href={`/${pg.slug}`} target="_blank" rel="noreferrer" className="text-xs text-primary hover:underline">View /{pg.slug} ↗</a>}>
      <p className="mb-3 text-sm text-muted">Safepay (and the banks behind it) check that your website has Terms, Privacy, Refund and Delivery pages before switching on live payments. They are public at <code>/terms</code>, <code>/privacy</code>, <code>/refund</code> and <code>/delivery</code>, linked from the sign-in and sign-up pages.</p>
      <div className="mb-3 flex flex-wrap gap-1">{pages.map((q, i) => (
        <button key={q.slug} onClick={() => setCur(i)} className={`rounded-lg px-3 py-1.5 text-sm ${i === cur ? 'bg-primary text-white' : 'border border-border hover:bg-bg'}`}>{q.title}{!q.body && ' (empty)'}</button>))}</div>
      <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); run(() => api(`/platform/legal/${pg.slug}`, json('PUT', { title: pg.title, body: pg.body })).then(() => undefined), `${pg.title} saved.`); }}>
        <Field label="Title" error={fieldError(err, 'title')}><input className={ctl} required value={pg.title} onChange={(e) => upd({ title: e.target.value })} /></Field>
        <Field label="Text" hint="Plain text. Empty lines start a new paragraph; a line starting with # becomes a heading.">
          <textarea className={`${ctl} h-80 py-2 font-mono text-xs leading-relaxed`} value={pg.body} onChange={(e) => upd({ body: e.target.value })} />
        </Field>
        <button disabled={busy} className={btnPrimary}>Save {pg.title}</button>
      </form>
    </Card>
  );
}

function Modules({ run, busy }: P) {
  const [mods, setMods] = useState<Module[]>([]);
  useEffect(() => { api<S>('/platform/settings').then((r) => setMods(r.modules)).catch(() => {}); }, []);
  return (
    <Card title="Parts of the product">
      <p className="mb-3 text-sm text-muted">Switch a part off for <b className="text-text">every shop</b>, for example while you fix a problem in it. Shops don’t see it in the menu and can’t open it. Their data stays safe.</p>
      <ul className="divide-y divide-border">{mods.map((m, i) => (
        <li key={m.key} className="flex items-center gap-3 py-2.5 text-sm">
          <span className="flex-1">{m.label}</span>
          <label className="flex items-center gap-2"><input type="checkbox" checked={m.on} onChange={(e) => setMods(mods.map((x, j) => (j === i ? { ...x, on: e.target.checked } : x)))} /> {m.on ? 'On' : 'Off'}</label>
        </li>))}</ul>
      <button disabled={busy} className={`${btnPrimary} mt-3`} onClick={() => run(() => api('/platform/settings', json('PUT', { modules_off: mods.filter((m) => !m.on).map((m) => m.key) })).then(() => undefined), 'Saved. Shops see the change the next time they open a page.')}>Save</button>
    </Card>
  );
}

function Manual({ run, busy }: P) {
  const [methods, setMethods] = useState<Method[]>([]);
  useEffect(() => { api<S>('/platform/settings').then((r) => setMethods(r.manual_methods)).catch(() => {}); }, []);
  const upd = (i: number, x: Partial<Method>) => setMethods(methods.map((m, j) => (j === i ? { ...m, ...x } : m)));
  return (
    <Card title="Manual payments (optional)">
      <p className="mb-3 text-sm text-muted">Off by default: with Safepay on, shops pay online and nothing needs approving. Switch one on only if you also want shops to send money directly to your account and upload a receipt; you then approve it under Payments.</p>
      <div className="space-y-3">{methods.map((m, i) => (
        <div key={m.key} className="grid gap-2 rounded-lg border border-border p-3 sm:grid-cols-[auto_1fr_2fr]">
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={m.enabled} onChange={(e) => upd(i, { enabled: e.target.checked })} /> On</label>
          <input className={ctl} value={m.label} onChange={(e) => upd(i, { label: e.target.value })} aria-label="Name" />
          <textarea className={`${ctl} h-20 py-2`} value={m.details} onChange={(e) => upd(i, { details: e.target.value })} placeholder="Account title, number / IBAN, bank name…" aria-label="Details" />
        </div>))}</div>
      <button disabled={busy} className={`${btnPrimary} mt-3`} onClick={() => run(() => api('/platform/settings', json('PUT', { manual_methods: methods })).then(() => undefined), 'Saved.')}>Save</button>
    </Card>
  );
}

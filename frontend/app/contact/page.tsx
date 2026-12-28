import type { Metadata } from 'next';
import Link from 'next/link';
import { getSite, waLink } from '@/components/landing/site';
import { LegalLinks } from '@/components/site/LegalPage';

export const metadata: Metadata = { title: 'Contact us' };

/** Public merchant and support contact details, from Settings → General in the super admin panel. */
export default async function Contact() {
  const s = await getSite();
  const wa = waLink(s.support_whatsapp);
  const rows: [string, string, string?][] = [
    ['Business', s.company_name],
    ['Address', s.company_address],
    ['Email', s.support_email, `mailto:${s.support_email}`],
    ['Phone', s.support_phone, `tel:${s.support_phone}`],
    ['Phone (international)', /^0\d+$/.test(s.support_phone.replace(/\s|-/g, '')) ? s.support_phone.replace(/\s|-/g, '').replace(/^0/, '+92 ') : ''],
    ['WhatsApp', s.support_whatsapp, wa],
  ];
  const filled = rows.filter(([, v]) => v);
  return (
    <main className="mx-auto max-w-3xl px-4 py-10">
      <Link href="/" className="text-sm font-bold text-primary">{s.product_name || 'MobiFlow'}</Link>
      <h1 className="mt-6 text-2xl font-bold">Contact us</h1>
      <p className="mt-2 text-muted">For help with your account, payments or refunds.</p>
      {filled.length === 0 ? <p className="mt-6 text-muted">Contact details are not available right now.</p> : (
        <dl className="mt-6 space-y-4">
          {filled.map(([label, value, href]) => (
            <div key={label}>
              <dt className="text-sm text-muted">{label}</dt>
              <dd className="font-medium">{href ? <a href={href} className="hover:underline">{value}</a> : value}</dd>
            </div>))}
        </dl>)}
      <section className="mt-10">
        <h2 className="text-lg font-bold">Complaints and queries</h2>
        <p className="mt-2 leading-relaxed">
          For any complaint or query about this website or our service, {s.support_phone ? <>call <a href={`tel:${s.support_phone}`} className="font-medium hover:underline">{s.support_phone}</a></> : 'call us'}
          {s.support_email ? <> or email <a href={`mailto:${s.support_email}`} className="font-medium hover:underline">{s.support_email}</a></> : null}.
          We reply within 3 days of receiving your complaint with a solution or, if we need more time to check, the date by which it will be resolved.
        </p>
        <p className="mt-2 text-sm text-muted">For refunds, please also read our <Link href="/refund" className="underline">Refund &amp; Cancellation Policy</Link>.</p>
      </section>
      <LegalLinks className="mt-10" />
    </main>
  );
}

import type { Metadata } from 'next';
import { cookies, headers } from 'next/headers';
import { redirect } from 'next/navigation';
import Landing from '@/components/landing/Landing';
import { DEFAULT_HEADLINE, DEFAULT_SUB, SITE_URL, getSite } from '@/components/landing/site';

export async function generateMetadata(): Promise<Metadata> {
  const s = await getSite();
  const name = s.product_name || 'MobiFlow';
  const title = `${name} | ${s.headline || DEFAULT_HEADLINE}`;
  const description = s.subheadline || 'Mobile shop software: IMEI stock, sales with thermal receipts, purchases, branches, customer and supplier khata, expenses and profit. Made in Pakistan, for phone shops everywhere.';
  return {
    metadataBase: new URL(SITE_URL),
    title, description,
    alternates: { canonical: '/' },
    keywords: ['mobile shop software', 'mobile shop POS Pakistan', 'IMEI inventory', 'phone shop accounting', 'khata app', 'mobile shop management'],
    openGraph: { type: 'website', url: '/', siteName: name, title, description, locale: 'en_US' },
    twitter: { card: 'summary_large_image', title, description },
  };
}

/** The website's home page. A signed-in shop goes straight to its dashboard. */
export default async function Home() {
  if ((await cookies()).get('mf_session')) redirect('/dashboard');
  const site = await getSite();
  // visitors from outside Pakistan see US-dollar prices first (country from the hosting's geo header, when there is one)
  const h = await headers();
  const country = (h.get('cf-ipcountry') ?? h.get('x-vercel-ip-country') ?? h.get('x-country-code') ?? '').toUpperCase();
  const abroad = country !== '' && country !== 'PK' && country !== 'XX';
  const jsonLd = {
    '@context': 'https://schema.org', '@type': 'SoftwareApplication', name: site.product_name || 'MobiFlow',
    applicationCategory: 'BusinessApplication', operatingSystem: 'Web', description: site.subheadline || DEFAULT_SUB, url: SITE_URL,
    ...(site.plans.length ? { offers: site.plans.map((p) => ({ '@type': 'Offer', name: p.name, price: p.monthly, priceCurrency: p.currency })) } : {}),
  };
  return (
    <>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, '\\u003c') }} />
      <Landing site={site} abroad={abroad} />
    </>
  );
}

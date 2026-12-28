import { connection } from 'next/server';

/** Website data, read on the server from the backend's public endpoint. Falls back to defaults if the API is down. */
export type SitePlan = { code: string; name: string; currency: string; monthly: number; yearly: number | null; monthly_usd: number | null; yearly_usd: number | null; max_branches: number | null; max_users: number | null };
export type Site = {
  product_name: string; support_email: string; support_phone: string; support_whatsapp: string;
  company_name: string; company_address: string; signup_open: boolean; trial_days: number;
  headline: string; subheadline: string; plans: SitePlan[];
};

const API = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000/api/v1';
export const SITE_URL = (process.env.NEXT_PUBLIC_SITE_URL ?? 'http://localhost:3000').replace(/\/$/, '');

export const FALLBACK: Site = {
  product_name: 'MobiFlow', support_email: '', support_phone: '', support_whatsapp: '', company_name: '', company_address: '',
  signup_open: true, trial_days: 14, headline: '', subheadline: '', plans: [],
};

export async function getSite(): Promise<Site> {
  // Only on a visit, never during `next build`: a sleeping backend would stop the build, or be saved as empty contact details.
  await connection();
  try {
    const r = await fetch(`${API}/public/site`, { headers: { Accept: 'application/json' }, next: { revalidate: 60 }, signal: AbortSignal.timeout(10_000) });
    if (!r.ok) return FALLBACK;
    const s = (await r.json()) as Partial<Site>;
    return { ...FALLBACK, ...s, plans: s.plans ?? [], headline: s.headline ?? '', subheadline: s.subheadline ?? '' };
  } catch {
    return FALLBACK;
  }
}

export const DEFAULT_HEADLINE = 'Run your mobile shop by IMEI, not by guesswork';
export const DEFAULT_SUB = 'Stock, sales, purchases, branches and every customer and supplier account in one place. Know which phone is where, who owes you what, and how much you really earned today.';

export const pkr = (n: number, currency = 'PKR') => currency === 'USD' ? `$${n.toLocaleString('en-US', { maximumFractionDigits: 2 })}` : `${currency === 'PKR' ? 'Rs' : currency} ${Math.round(n).toLocaleString('en-PK')}`;
export const waLink = (num: string, text?: string) => {
  const d = num.replace(/\D/g, '').replace(/^0/, '92');
  return d ? `https://wa.me/${d}${text ? `?text=${encodeURIComponent(text)}` : ''}` : '';
};

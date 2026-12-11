import { useSession } from './session';

export const n = (v?: string | number | null) => (v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString('en-PK'));

const SYMBOL: Record<string, string> = { PKR: 'Rs.', USD: '$', EUR: '€', GBP: '£', INR: '₹', BDT: '৳', LKR: 'Rs', NPR: 'Rs', TRY: '₺', NGN: '₦' };

/** The shop's own currency (chosen at sign-up, changeable in Shop settings): "Rs.", "AED", "$"… */
export const cur = (code?: string | null) => {
  const c = (code ?? useSession.getState().user?.shop?.currency ?? 'PKR').toUpperCase();
  return SYMBOL[c] ?? c;
};

/** An amount with the shop's currency: "Rs. 41,500", "AED 1,250". */
export const money = (v?: string | number | null, code?: string | null) => (v === null || v === undefined || v === '' ? '—' : `${cur(code)} ${n(v)}`);

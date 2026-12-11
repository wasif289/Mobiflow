const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

const below100 = (n: number) => (n < 20 ? ONES[n] : `${TENS[Math.floor(n / 10)]}${n % 10 ? ' ' + ONES[n % 10] : ''}`);
const below1000 = (n: number) => `${n >= 100 ? ONES[Math.floor(n / 100)] + ' Hundred' + (n % 100 ? ' ' : '') : ''}${below100(n % 100)}`;

/** Pakistani grouping: 1,25,000 = One Lakh Twenty Five Thousand. */
function wholeInWords(n: number): string {
  if (n === 0) return 'Zero';
  const parts: string[] = [];
  const crore = Math.floor(n / 10_000_000); n %= 10_000_000;
  const lakh = Math.floor(n / 100_000); n %= 100_000;
  const thousand = Math.floor(n / 1000); n %= 1000;
  if (crore) parts.push(`${wholeInWords(crore)} Crore`);
  if (lakh) parts.push(`${below100(lakh)} Lakh`);
  if (thousand) parts.push(`${below100(thousand)} Thousand`);
  if (n) parts.push(below1000(n));
  return parts.join(' ');
}

/** International grouping: 1,250,000 = One Million Two Hundred Fifty Thousand. */
function wholeInWordsIntl(n: number): string {
  if (n === 0) return 'Zero';
  const parts: string[] = [];
  for (const [size, name] of [[1_000_000_000, 'Billion'], [1_000_000, 'Million'], [1000, 'Thousand']] as const) {
    if (n >= size) { parts.push(`${below1000(Math.floor(n / size))} ${name}`); n %= size; }
  }
  if (n) parts.push(below1000(n));
  return parts.join(' ');
}

/** Currency names for "amount in words": [whole, fraction, lakh/crore grouping]. */
const NAMES: Record<string, [string, string, boolean]> = {
  PKR: ['Rupees', 'Paisa', true], INR: ['Rupees', 'Paise', true], BDT: ['Taka', 'Poisha', true], NPR: ['Rupees', 'Paisa', true], LKR: ['Rupees', 'Cents', false],
  USD: ['Dollars', 'Cents', false], CAD: ['Dollars', 'Cents', false], AUD: ['Dollars', 'Cents', false], NZD: ['Dollars', 'Cents', false],
  AED: ['Dirhams', 'Fils', false], SAR: ['Riyals', 'Halalas', false], QAR: ['Riyals', 'Dirhams', false], OMR: ['Rials', 'Baisa', false],
  KWD: ['Dinars', 'Fils', false], BHD: ['Dinars', 'Fils', false], GBP: ['Pounds', 'Pence', false], EUR: ['Euros', 'Cents', false],
  TRY: ['Lira', 'Kuruş', false], EGP: ['Pounds', 'Piastres', false], MYR: ['Ringgit', 'Sen', false], ZAR: ['Rand', 'Cents', false],
};

/** "25000.50" -> "Rupees Twenty Five Thousand and Fifty Paisa Only" (in the shop's currency; Pakistani shops get rupees). */
export function amountInWords(amount: string | number, currency = 'PKR'): string {
  const code = currency.toUpperCase();
  const [major, minor, southAsian] = NAMES[code] ?? [code, 'Cents', false];
  const words = southAsian ? wholeInWords : wholeInWordsIntl;
  const [w, p = '0'] = String(Number(amount).toFixed(2)).split('.');
  const whole = Number(w);
  const fraction = Number(p.padEnd(2, '0').slice(0, 2));
  if (whole === 0 && fraction) return `${below100(fraction)} ${minor} Only`;
  return `${major} ${words(whole)}${fraction ? ` and ${below100(fraction)} ${minor}` : ''} Only`;
}

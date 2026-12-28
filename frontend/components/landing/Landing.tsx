import Link from 'next/link';
import {
  ArrowRight, Boxes, Building2, ChevronDown, FileSpreadsheet, MessageCircle, Printer, Receipt, RotateCcw,
  ScanLine, ShieldCheck, Smartphone, TrendingUp, Truck, Users, Wallet, X,
} from 'lucide-react';
import AppPreview from './AppPreview';
import Pricing from './Pricing';
import { DEFAULT_SUB, waLink, type Site } from './site';

const PROBLEMS = [
  'Which customer bought this IMEI?',
  'The register says 40 phones, the shelf has 37',
  'Supplier balances live in a diary',
  'Customer credit (udhaar) gets forgotten',
  '“We never received those phones” from the other branch',
  'Real profit is known only at month end',
];

const FEATURES: [React.ComponentType<{ size?: number; className?: string }>, string, string][] = [
  [ScanLine, 'Every phone by IMEI', 'Phones come in by IMEI on purchase and go out by IMEI on sale. Search any IMEI to see when you bought it, from whom, who bought it and your profit on it.'],
  [Receipt, 'Fast sales and receipts', 'Scan or type the IMEI, pick the customer and save. Print an 80 mm thermal slip or an A4 invoice, or save it as PDF. Keyboard shortcuts for busy counters.'],
  [Truck, 'Purchases and suppliers', 'Record a purchase with all its IMEIs in one go. Stock goes up and the supplier’s balance updates by itself.'],
  [Wallet, 'Customer and supplier khata', 'Who owes you, whom you owe, and every payment and receipt in between, in your own currency. Receivable and payable totals always up to date.'],
  [Building2, 'Many branches, one owner', 'Each branch has its own stock. Send phones from one branch to another; the other side receives them, so nothing goes missing on the way.'],
  [RotateCcw, 'Returns done right', 'Take a phone back by its IMEI. It returns to stock and the customer’s balance is corrected.'],
  [TrendingUp, 'Expenses and real profit', 'Rent, salaries, tea: record daily expenses. The dashboard shows today’s sales, profit and stock at a glance.'],
  [Users, 'Staff and permissions', 'Give every salesman their own login and decide what each one may see and do. The owner sees everything.'],
  [Boxes, 'Catalog that fits phones', 'Brands, models, storage variants and colours, so stock reports read the way your shop thinks.'],
  [FileSpreadsheet, 'Excel, PDF and CSV', 'Export any list, from stock to sales to khata, for your accountant or your own records.'],
  [Smartphone, 'Works on your phone', 'Open it in the browser on a computer, tablet or phone. Install it on your phone’s home screen like an app.'],
  [ShieldCheck, 'Your data stays yours', 'Every shop’s data is kept separate from every other shop, and only the people you add can sign in. Export everything whenever you want.'],
];

const STEPS = [
  ['Create your shop', 'Sign up with your shop name. Your first branch and owner login are ready in a minute.'],
  ['Add your stock', 'Enter your current phones by IMEI as an opening purchase, add your customers and suppliers with their opening balances.'],
  ['Sell and relax', 'Make sales from the counter, print slips and watch profit and khata update on their own.'],
];

export default function Landing({ site, abroad = false }: { site: Site; abroad?: boolean }) {
  const name = site.product_name || 'MobiFlow';
  const trial = site.trial_days;
  const cta = site.signup_open ? (trial > 0 ? `Start ${trial}-day free trial` : 'Create your shop') : 'Talk to us';
  const ctaHref = site.signup_open ? '/register' : '#contact';
  const wa = waLink(site.support_whatsapp, `Assalam o Alaikum, I want to know more about ${name}.`);
  const year = new Date().getFullYear();

  const faqs: [string, string][] = [
    ['Is it made for mobile phone shops?', `Yes. ${name} is built around IMEI numbers: every phone is bought, transferred, sold and returned by its IMEI, so you always know where each handset is and what you earned on it.`],
    ['Do I need to install anything?', 'No. It runs in the browser on any computer, tablet or phone. You can also add it to your phone’s home screen. For slips, any 80 mm thermal printer that works with your computer is fine.'],
    ['Can I use it for more than one branch?', 'Yes. Each branch keeps its own stock and you move phones between branches with transfers. The number of branches depends on your plan.'],
    ['How does the free trial work?', trial > 0 ? `You get ${trial} days free with every feature and no card needed. When it ends, choose a plan to continue. Nothing you entered is deleted.` : 'Create your shop and choose a plan when you are ready.'],
    ['Can I use it outside Pakistan?', `Yes. Pick your country when you sign up: your sales, receipts and khata are in your own currency (AED, SAR, GBP, USD and more) and “today” follows your own time zone. Shops outside Pakistan pay the subscription in US dollars by card.`],
    ['How do I pay?', 'From the Billing page inside the app. In Pakistan: JazzCash, Easypaisa, debit or credit card, or your bank account, through Safepay’s secure page. In other countries: by debit or credit card in US dollars. Your plan switches on as soon as the payment is done.'],
    ['Is my shop’s data safe?', 'Every shop’s data is kept separate from every other shop, sign-in is protected, and you can export your data to Excel at any time.'],
    ['Can I cancel?', 'Yes, at any time. You simply stop renewing. See our refund policy for payments already made.'],
  ];

  return (
    <div className="relative min-h-screen overflow-x-clip bg-[#060a14] text-slate-300 antialiased" style={{ fontFamily: 'var(--font-inter), ui-sans-serif, system-ui, sans-serif' }}>
      <div aria-hidden className="pointer-events-none absolute left-1/2 top-[-280px] h-[560px] w-[1000px] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,#2f6bff_0%,#1d3fae_45%,transparent)] opacity-60 blur-2xl" />

      {/* Navigation */}
      <header className="sticky top-0 z-40 border-b border-white/5 bg-[#060a14]/75 backdrop-blur-lg">
        <nav aria-label="Main" className="mx-auto flex h-16 max-w-6xl items-center gap-6 px-4 sm:px-6">
          <Link href="/" className="flex items-center gap-2.5 font-semibold text-white">
            <span className="grid size-8 place-items-center rounded-lg bg-gradient-to-br from-blue-500 to-indigo-700 text-[13px] font-black tracking-tight">MF</span>{name}
          </Link>
          <div className="hidden items-center gap-6 text-sm md:flex">
            {[['#features', 'Features'], ['#how', 'How it works'], ['#pricing', 'Pricing'], ['#faq', 'FAQ']].map(([h, l]) => <a key={h} href={h} className="hover:text-white">{l}</a>)}
          </div>
          <div className="ml-auto flex items-center gap-2">
            <Link href="/login" className="hidden rounded-lg px-3 py-2 text-sm font-medium hover:text-white sm:block">Log in</Link>
            <Link href={ctaHref} className="rounded-lg bg-blue-500 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-400">{site.signup_open ? 'Start free' : 'Contact us'}</Link>
            <details className="relative md:hidden">
              <summary className="cursor-pointer list-none rounded-lg border border-white/10 px-3 py-2 text-sm text-white" aria-label="Menu">☰</summary>
              <div className="absolute right-0 mt-2 w-48 space-y-1 rounded-xl border border-white/10 bg-[#0d1424] p-2 text-sm shadow-xl">
                {[['#features', 'Features'], ['#how', 'How it works'], ['#pricing', 'Pricing'], ['#faq', 'FAQ'], ['/login', 'Log in']].map(([h, l]) => <a key={h} href={h} className="block rounded-lg px-3 py-2 hover:bg-white/5 hover:text-white">{l}</a>)}
              </div>
            </details>
          </div>
        </nav>
      </header>

      <main>
        {/* Hero */}
        <section className="relative px-4 pb-24 pt-16 text-center sm:px-6 sm:pt-24">
          <p className="mx-auto mb-5 w-fit rounded-full border border-blue-400/30 bg-blue-500/10 px-4 py-1.5 text-xs font-medium text-blue-200">Made for mobile phone shops · in Pakistan and worldwide</p>
          <h1 className="mx-auto max-w-4xl text-4xl font-bold leading-[1.1] tracking-tight text-white sm:text-6xl">
            {site.headline || <>Run your mobile shop by <span className="bg-gradient-to-r from-sky-300 to-blue-500 bg-clip-text text-transparent">IMEI</span>, not by guesswork</>}
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-base leading-relaxed text-slate-400 sm:text-lg">{site.subheadline || DEFAULT_SUB}</p>
          <div className="mt-9 flex flex-wrap justify-center gap-3">
            <Link href={ctaHref} className="inline-flex items-center gap-2 rounded-xl bg-blue-500 px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-blue-500/30 hover:bg-blue-400">{cta} <ArrowRight size={16} /></Link>
            {wa ? <a href={wa} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 rounded-xl border border-white/15 px-6 py-3.5 text-sm font-semibold text-white hover:bg-white/5"><MessageCircle size={16} /> Ask on WhatsApp</a>
              : <Link href="/login" className="rounded-xl border border-white/15 px-6 py-3.5 text-sm font-semibold text-white hover:bg-white/5">I have an account</Link>}
          </div>
          <p className="mt-4 text-xs text-slate-500">No card needed · Every feature in the trial · Your shop’s data kept private</p>
          <AppPreview />
        </section>

        {/* Problems */}
        <section className="px-4 py-20 text-center sm:px-6">
          <h2 className="mx-auto max-w-3xl text-3xl font-bold tracking-tight text-white sm:text-4xl">Does this sound like your shop?</h2>
          <p className="mx-auto mt-4 max-w-xl text-slate-400">Registers, diaries and memory work until the shop grows. Then money leaks out quietly.</p>
          <ul className="mx-auto mt-10 flex max-w-4xl flex-wrap justify-center gap-3">
            {PROBLEMS.map((p) => (
              <li key={p} className="flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.03] px-4 py-2.5 text-sm text-slate-300">
                <X size={14} className="shrink-0 text-red-400" aria-hidden />{p}
              </li>))}
          </ul>
          <p className="mx-auto mt-8 max-w-xl text-sm text-slate-400">{name} fixes each of these by tracking every phone from the day you buy it to the day you sell it.</p>
        </section>

        {/* Features */}
        <section id="features" className="scroll-mt-20 px-4 py-20 sm:px-6">
          <div className="mx-auto max-w-6xl">
            <h2 className="text-center text-3xl font-bold tracking-tight text-white sm:text-4xl">Everything a phone shop runs on</h2>
            <p className="mx-auto mt-4 max-w-xl text-center text-slate-400">Built for how mobile shops actually work: IMEIs, udhaar, suppliers and more than one counter.</p>
            <div className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {FEATURES.map(([Icon, t, d]) => (
                <div key={t} className="rounded-2xl border border-white/10 bg-white/[0.03] p-6 transition hover:border-blue-400/40 hover:bg-white/[0.05]">
                  <span className="grid size-10 place-items-center rounded-xl bg-blue-500/15 text-blue-300"><Icon size={20} /></span>
                  <h3 className="mt-4 font-semibold text-white">{t}</h3>
                  <p className="mt-2 text-sm leading-relaxed text-slate-400">{d}</p>
                </div>))}
            </div>
          </div>
        </section>

        {/* Print highlight */}
        <section className="px-4 py-12 sm:px-6">
          <div className="mx-auto flex max-w-5xl flex-col items-center gap-6 rounded-3xl border border-white/10 bg-gradient-to-r from-blue-600/20 via-indigo-600/10 to-transparent p-8 text-center sm:flex-row sm:text-left">
            <span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-white/10 text-white"><Printer size={26} /></span>
            <div className="flex-1">
              <h3 className="text-xl font-semibold text-white">A proper receipt for every customer</h3>
              <p className="mt-1 text-sm text-slate-400">Thermal slip or A4 invoice with your shop name, the IMEI of every phone and the balance due. Customers trust a shop that gives a real receipt.</p>
            </div>
          </div>
        </section>

        {/* How it works */}
        <section id="how" className="scroll-mt-20 px-4 py-20 sm:px-6">
          <div className="mx-auto max-w-5xl text-center">
            <h2 className="text-3xl font-bold tracking-tight text-white sm:text-4xl">Up and running today</h2>
            <p className="mx-auto mt-4 max-w-xl text-slate-400">No installation, no training course. If you can use WhatsApp, you can use {name}.</p>
            <ol className="mt-12 grid gap-5 text-left md:grid-cols-3">
              {STEPS.map(([t, d], i) => (
                <li key={t} className="relative rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                  <span className="grid size-9 place-items-center rounded-full bg-blue-500 text-sm font-bold text-white">{i + 1}</span>
                  <h3 className="mt-4 font-semibold text-white">{t}</h3>
                  <p className="mt-2 text-sm leading-relaxed text-slate-400">{d}</p>
                </li>))}
            </ol>
          </div>
        </section>

        {/* Pricing */}
        <section id="pricing" className="scroll-mt-20 px-4 py-20 sm:px-6">
          <h2 className="text-center text-3xl font-bold tracking-tight text-white sm:text-4xl">Simple, honest pricing</h2>
          <p className="mx-auto mt-4 max-w-xl text-center text-slate-400">{trial > 0 ? `Every plan starts with a ${trial}-day free trial. ` : ''}Pick the plan that fits the size of your shop; every plan has every feature. Rupees for shops in Pakistan, US dollars everywhere else.</p>
          <Pricing plans={site.plans} trialDays={trial} signupOpen={site.signup_open} abroad={abroad} />
        </section>

        {/* FAQ */}
        <section id="faq" className="scroll-mt-20 px-4 py-20 sm:px-6">
          <div className="mx-auto max-w-3xl">
            <h2 className="text-center text-3xl font-bold tracking-tight text-white sm:text-4xl">Questions shop owners ask</h2>
            <div className="mt-10 divide-y divide-white/10 rounded-2xl border border-white/10 bg-white/[0.02]">
              {faqs.map(([q, a]) => (
                <details key={q} className="group px-5 py-4 [&_summary::-webkit-details-marker]:hidden">
                  <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-medium text-white">{q}<ChevronDown size={18} className="shrink-0 text-slate-500 transition group-open:rotate-180" /></summary>
                  <p className="mt-3 text-sm leading-relaxed text-slate-400">{a}</p>
                </details>))}
            </div>
          </div>
        </section>

        {/* Final call to action */}
        <section id="contact" className="scroll-mt-20 px-4 pb-24 pt-10 sm:px-6">
          <div className="relative mx-auto max-w-5xl overflow-hidden rounded-3xl border border-blue-400/30 bg-gradient-to-br from-blue-600 to-indigo-800 px-6 py-14 text-center">
            <div aria-hidden className="absolute -right-20 -top-20 size-72 rounded-full bg-white/10 blur-2xl" />
            <h2 className="relative text-3xl font-bold tracking-tight text-white sm:text-4xl">Know every phone. Every rupee. Every day.</h2>
            <p className="relative mx-auto mt-4 max-w-xl text-blue-100">{trial > 0 ? `Try ${name} free for ${trial} days with your real stock.` : `Start using ${name} with your real stock today.`}</p>
            <div className="relative mt-8 flex flex-wrap justify-center gap-3">
              {site.signup_open && <Link href="/register" className="rounded-xl bg-white px-6 py-3.5 text-sm font-semibold text-blue-700 hover:bg-blue-50">{cta}</Link>}
              {wa && <a href={wa} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 rounded-xl border border-white/40 px-6 py-3.5 text-sm font-semibold text-white hover:bg-white/10"><MessageCircle size={16} /> WhatsApp {site.support_whatsapp}</a>}
              {!site.signup_open && !wa && site.support_phone && <a href={`tel:${site.support_phone}`} className="rounded-xl bg-white px-6 py-3.5 text-sm font-semibold text-blue-700">Call {site.support_phone}</a>}
            </div>
          </div>
        </section>
      </main>

      <footer className="border-t border-white/10 px-4 py-10 text-sm sm:px-6">
        <div className="mx-auto flex max-w-6xl flex-col gap-6 md:flex-row md:justify-between">
          <div className="space-y-1">
            <div className="flex items-center gap-2 font-semibold text-white"><span className="grid size-7 place-items-center rounded-md bg-gradient-to-br from-blue-500 to-indigo-700 text-[11px] font-black">MF</span>{name}</div>
            {site.company_name && <div className="text-slate-400">{site.company_name}</div>}
            {site.company_address && <div className="text-slate-500">{site.company_address}</div>}
            <div className="text-slate-500">{[site.support_email, site.support_phone].filter(Boolean).join(' · ')}</div>
          </div>
          <nav aria-label="Footer" className="flex flex-wrap gap-x-6 gap-y-2 text-slate-400">
            <a href="#pricing" className="hover:text-white">Pricing</a>
            <Link href="/login" className="hover:text-white">Log in</Link>
            <Link href="/terms" className="hover:text-white">Terms</Link>
            <Link href="/privacy" className="hover:text-white">Privacy</Link>
            <Link href="/refund" className="hover:text-white">Refunds &amp; cancellation</Link>
            <Link href="/delivery" className="hover:text-white">Delivery</Link>
            <Link href="/contact" className="hover:text-white">Contact</Link>
          </nav>
        </div>
        <p className="mx-auto mt-8 max-w-6xl text-xs text-slate-600">© {year} {site.company_name || name}. All rights reserved.</p>
      </footer>

      {wa && (
        <a href={wa} target="_blank" rel="noreferrer" aria-label="Chat with us on WhatsApp"
          className="fixed bottom-5 right-5 z-50 grid size-14 place-items-center rounded-full bg-[#25d366] text-white shadow-lg shadow-black/40 transition hover:scale-105">
          <MessageCircle size={26} />
        </a>)}
    </div>
  );
}


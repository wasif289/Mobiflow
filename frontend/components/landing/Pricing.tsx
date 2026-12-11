'use client';
import { useState } from 'react';
import Link from 'next/link';
import { Check } from 'lucide-react';
import { pkr, type SitePlan } from './site';

/** Pricing cards with a Monthly / Yearly switch. Plans and prices come from the super admin panel. */
export default function Pricing({ plans: all, trialDays, signupOpen, abroad }: { plans: SitePlan[]; trialDays: number; signupOpen: boolean; abroad: boolean }) {
  // Pakistani shops pay in rupees; shops in other countries in US dollars (only plans with a dollar price are offered to them)
  const usdPlans = all.filter((p) => p.monthly_usd);
  const [usd, setUsd] = useState(abroad && usdPlans.length > 0);
  const plans = usd ? usdPlans.map((p) => ({ ...p, currency: 'USD', monthly: p.monthly_usd as number, yearly: p.yearly_usd })) : all;
  const hasYearly = plans.some((p) => p.yearly);
  const [yearly, setYearly] = useState(false);
  const popular = plans.length >= 3 ? 1 : -1;

  if (plans.length === 0) return <p className="mt-10 text-center text-sm text-slate-400">Plans will be listed here soon.</p>;
  return (
    <>
      {usdPlans.length > 0 && (
        <div className="mx-auto mt-8 flex w-fit items-center gap-2 text-sm text-slate-400">
          Your shop is in
          <div className="flex rounded-full border border-white/10 bg-white/5 p-1" role="group" aria-label="Where is your shop?">
            {[false, true].map((u) => (
              <button key={String(u)} type="button" onClick={() => setUsd(u)} aria-pressed={usd === u}
                className={`rounded-full px-4 py-1.5 font-medium transition ${usd === u ? 'bg-white text-slate-900' : 'text-slate-300 hover:text-white'}`}>
                {u ? 'Another country (USD)' : 'Pakistan (PKR)'}
              </button>))}
          </div>
        </div>)}
      {hasYearly && (
        <div className="mx-auto mt-4 flex w-fit rounded-full border border-white/10 bg-white/5 p-1 text-sm" role="group" aria-label="Billing period">
          {[false, true].map((y) => (
            <button key={String(y)} type="button" onClick={() => setYearly(y)} aria-pressed={yearly === y}
              className={`rounded-full px-5 py-2 font-medium transition ${yearly === y ? 'bg-white text-slate-900' : 'text-slate-300 hover:text-white'}`}>
              {y ? 'Yearly' : 'Monthly'}
            </button>))}
        </div>)}
      <div className={`mx-auto mt-10 grid max-w-5xl gap-5 ${plans.length >= 3 ? 'md:grid-cols-3' : plans.length === 2 ? 'md:grid-cols-2 max-w-3xl' : 'max-w-sm'}`}>
        {plans.map((p, i) => {
          const price = yearly && p.yearly ? p.yearly : p.monthly;
          const save = p.yearly ? Math.round((1 - p.yearly / (p.monthly * 12)) * 100) : 0;
          const top = i === popular;
          return (
            <div key={p.code} className={`relative flex flex-col rounded-2xl border p-6 ${top ? 'border-blue-400/60 bg-gradient-to-b from-blue-500/15 to-white/[0.03] shadow-[0_0_60px_-15px] shadow-blue-500/50' : 'border-white/10 bg-white/[0.03]'}`}>
              {top && <span className="absolute -top-3 left-6 rounded-full bg-blue-500 px-3 py-1 text-xs font-semibold text-white">Most popular</span>}
              <h3 className="text-lg font-semibold text-white">{p.name}</h3>
              <div className="mt-3 flex items-baseline gap-1.5">
                <span className="text-4xl font-bold tracking-tight text-white">{pkr(price, p.currency)}</span>
                <span className="text-sm text-slate-400">/ {yearly && p.yearly ? 'year' : 'month'}</span>
              </div>
              <p className="mt-1 h-5 text-xs text-emerald-400">{yearly && save > 0 ? `You save ${save}% compared to monthly` : ''}</p>
              <ul className="mt-5 space-y-2.5 text-sm text-slate-300">
                {[
                  p.max_branches === null ? 'Unlimited branches' : `${p.max_branches} branch${p.max_branches > 1 ? 'es' : ''}`,
                  p.max_users === null ? 'Unlimited users' : `Up to ${p.max_users} users`,
                  'Unlimited phones, sales and purchases',
                  'IMEI tracking, receipts and khata',
                  'Every feature included',
                ].map((f) => <li key={f} className="flex gap-2.5"><Check size={16} className="mt-0.5 shrink-0 text-emerald-400" aria-hidden />{f}</li>)}
              </ul>
              <Link href={signupOpen ? '/register' : '#contact'} className={`mt-7 rounded-xl px-4 py-3 text-center text-sm font-semibold transition ${top ? 'bg-blue-500 text-white hover:bg-blue-400' : 'bg-white/10 text-white hover:bg-white/15'}`}>
                {signupOpen ? (trialDays > 0 ? `Start ${trialDays}-day free trial` : 'Create your shop') : 'Talk to us'}
              </Link>
            </div>);
        })}
      </div>
      <p className="mt-6 text-center text-xs text-slate-500">{usd ? 'Pay online by debit or credit card, in US dollars.' : 'Pay online with JazzCash, Easypaisa, debit/credit card or bank account.'} No card needed to start the trial.</p>
    </>
  );
}

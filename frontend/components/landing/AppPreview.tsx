/** A drawn (not screenshot) preview of the app: a sale being made by IMEI, with its thermal slip. Pure markup, no data. */
export default function AppPreview() {
  const rows = [
    ['Samsung Galaxy A15', '128GB · Black', '35 491 2xx xxx 8810', '41,500'],
    ['Infinix Hot 40', '256GB · Gold', '86 701 5xx xxx 2207', '38,900'],
    ['Tecno Spark 20', '128GB · Blue', '35 822 0xx xxx 6194', '29,700'],
  ];
  return (
    <div className="relative mx-auto mt-14 max-w-5xl" aria-hidden>
      <div className="absolute -inset-x-10 -top-10 bottom-0 rounded-[40px] bg-blue-600/20 blur-3xl" />
      <div className="relative overflow-hidden rounded-2xl border border-white/10 bg-[#0d1424] text-left shadow-2xl shadow-black/60">
        <div className="flex items-center gap-1.5 border-b border-white/10 px-4 py-2.5">
          <span className="size-2.5 rounded-full bg-red-400/70" /><span className="size-2.5 rounded-full bg-amber-400/70" /><span className="size-2.5 rounded-full bg-emerald-400/70" />
          <span className="ml-3 truncate rounded-md bg-white/5 px-3 py-0.5 text-[11px] text-slate-400">yourshop · New sale</span>
        </div>
        <div className="grid grid-cols-[150px_1fr] max-md:grid-cols-1">
          <div className="space-y-1 border-r border-white/10 p-3 text-[12px] text-slate-400 max-md:hidden">
            {['Dashboard', 'Sales', 'Purchases', 'Inventory', 'Transfers', 'Customers', 'Suppliers', 'Expenses'].map((x, i) => (
              <div key={x} className={`rounded-md px-2.5 py-1.5 ${i === 1 ? 'bg-blue-500 text-white' : ''}`}>{x}</div>))}
          </div>
          <div className="p-4 sm:p-5">
            <div className="flex flex-wrap items-center gap-2">
              <div className="flex-1 rounded-lg border border-blue-400/50 bg-white/5 px-3 py-2 font-mono text-[12px] text-slate-300">Scan or type IMEI… <span className="animate-pulse text-blue-300">▍</span></div>
              <div className="rounded-lg bg-white/5 px-3 py-2 text-[12px] text-slate-300">Customer: <b className="text-white">Ali Mobile Zone</b></div>
            </div>
            <table className="mt-4 w-full text-[12px]">
              <thead className="text-slate-500"><tr><th className="pb-2 text-left font-medium">Phone</th><th className="pb-2 text-left font-medium max-sm:hidden">IMEI</th><th className="pb-2 text-right font-medium">Price</th></tr></thead>
              <tbody>{rows.map(([m, v, imei, p]) => (
                <tr key={imei} className="border-t border-white/5">
                  <td className="py-2.5"><div className="font-medium text-white">{m}</div><div className="text-slate-500">{v}</div></td>
                  <td className="py-2.5 font-mono text-slate-400 max-sm:hidden">{imei}</td>
                  <td className="py-2.5 text-right font-semibold text-white">{p}</td>
                </tr>))}</tbody>
            </table>
            <div className="mt-3 flex flex-wrap items-center justify-end gap-x-6 gap-y-1 border-t border-white/10 pt-3 text-[12px]">
              <span className="text-slate-400">Paid <b className="text-white">100,000</b></span>
              <span className="text-slate-400">Udhaar <b className="text-amber-300">10,100</b></span>
              <span className="text-slate-300">Total <b className="text-base text-white">Rs 110,100</b></span>
            </div>
            <div className="mt-4 grid grid-cols-3 gap-2 text-[11px] max-sm:grid-cols-1">
              {[['Today’s sales', 'Rs 284,600', 'text-white'], ['Profit today', 'Rs 21,350', 'text-emerald-400'], ['Phones in stock', '1,248', 'text-white']].map(([l, v, c]) => (
                <div key={l} className="rounded-lg border border-white/10 bg-white/[0.03] p-2.5"><div className="text-slate-500">{l}</div><div className={`mt-0.5 text-sm font-semibold ${c}`}>{v}</div></div>))}
            </div>
          </div>
        </div>
      </div>
      {/* thermal slip */}
      <div className="absolute -right-4 -bottom-10 hidden w-44 rotate-3 rounded-md bg-white p-3 font-mono text-[9px] leading-relaxed text-slate-800 shadow-2xl lg:block">
        <div className="text-center text-[11px] font-bold">YOUR SHOP</div>
        <div className="text-center text-slate-500">Hall Road, Lahore</div>
        <div className="my-1.5 border-t border-dashed border-slate-400" />
        <div className="flex justify-between"><span>Galaxy A15</span><span>41,500</span></div>
        <div className="text-slate-500">IMEI 3549…8810</div>
        <div className="flex justify-between"><span>Hot 40</span><span>38,900</span></div>
        <div className="flex justify-between"><span>Spark 20</span><span>29,700</span></div>
        <div className="my-1.5 border-t border-dashed border-slate-400" />
        <div className="flex justify-between font-bold"><span>TOTAL</span><span>110,100</span></div>
        <div className="mt-1 text-center text-slate-500">Thank you!</div>
      </div>
    </div>
  );
}

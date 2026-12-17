'use client';
import { useEffect, useState } from 'react';
import { DEVELOPER, NOTICE, userLine } from '@/lib/report';

/** Shown only on paper, under pages that are printed as they are (bills, statements, invoices). */
export default function PrintFooter() {
  const [lines, setLines] = useState<[string, string][]>([]);
  useEffect(() => {
    const fill = () => setLines(userLine());
    fill();
    window.addEventListener('beforeprint', fill);
    return () => window.removeEventListener('beforeprint', fill);
  }, []);
  return (
    <div className="mt-2 hidden flex-wrap justify-between gap-2 border-t border-black pt-1 text-[9px] leading-tight text-black print:flex">
      <div>{lines.map(([k, v]) => `${k}: ${v}`).join('  |  ')}</div>
      <div className="ml-auto text-right text-[8px]">{NOTICE}<br />{DEVELOPER}</div>
    </div>
  );
}

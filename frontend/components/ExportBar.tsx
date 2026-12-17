'use client';
import { useState } from 'react';
import { Copy, FileDown, FileSpreadsheet, FileText, Printer } from 'lucide-react';
import { runReport, type Report, type ReportKind } from '@/lib/report';
import { cn } from '@/lib/utils';

const BUTTONS: [ReportKind, string, typeof Copy][] = [
  ['csv', 'CSV', FileText], ['excel', 'Excel', FileSpreadsheet], ['pdf', 'PDF', FileDown], ['print', 'Print', Printer], ['copy', 'Copy', Copy],
];

/** The same five buttons for every table. `get` builds the report when a button is pressed. */
export default function ExportBar({ get, className }: { get: () => Report | Promise<Report>; className?: string }) {
  const [busy, setBusy] = useState<ReportKind | null>(null);
  const [note, setNote] = useState('');
  async function run(kind: ReportKind) {
    setBusy(kind); setNote('');
    try {
      await runReport(kind, await get());
      if (kind === 'copy') { setNote('Copied!'); setTimeout(() => setNote(''), 1500); }
    } catch (e) {
      setNote(e instanceof Error ? e.message : 'Export failed.');
    } finally { setBusy(null); }
  }
  return (
    <div className={cn('no-print flex flex-wrap items-center gap-1', className)}>
      {BUTTONS.map(([kind, name, Icon]) => (
        <button key={kind} type="button" disabled={busy !== null}
          title={kind === 'pdf' ? 'Print dialog mein “Save as PDF” chunein' : undefined} onClick={() => run(kind)}
          className="flex h-7 items-center gap-1 rounded-md border border-border bg-card px-2 text-xs hover:bg-bg disabled:opacity-50">
          <Icon className="size-3.5" />{name}
        </button>
      ))}
      {note && <span role="status" className="text-xs text-muted">{note}</span>}
    </div>
  );
}

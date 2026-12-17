/**
 * One report engine for every table: CSV, Excel, PDF, Print and Copy all carry the same
 * heading (sheet name), data, and footer (user, branch, system-generated note, developer).
 */
import { api } from './api';
import { downloadBlob as save } from './export';
import { usePlatform } from './platform';
import { useSession } from './session';

export const DEVELOPER = 'Developed by Zifranic Solution';
export const NOTICE = 'This is a system generated document.';

export type Report = {
  title: string;
  /** File name without extension. */
  file: string;
  /** Extra lines under the title, e.g. period, supplier, totals. */
  info?: [string, string][];
  head: string[];
  rows: (string | number | null | undefined)[][];
};
export type ReportKind = 'csv' | 'excel' | 'pdf' | 'print' | 'copy';
type Stamp = { shop: string; lines: [string, string][] };

/* ── header and footer details ── */
const shopNames: Record<string, string> = {};

export function userLine(): [string, string][] {
  const when = new Date().toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  if (typeof window !== 'undefined' && window.location.pathname.startsWith('/platform')) {
    const a = usePlatform.getState().admin;
    return [['User', a ? `${a.name} (${a.email})` : '—'], ['Role', 'Platform admin'], ['Generated on', when]];
  }
  const { user, branchId } = useSession.getState();
  const branch = user?.branches.find((b) => b.id === branchId);
  return [
    ['User', user ? `${user.name} (${user.username})` : '—'],
    ['Role', user?.role ?? '—'],
    ['Branch', branch ? `${branch.name} (${branch.code})` : 'All branches'],
    ['Generated on', when],
  ];
}

async function stamp(): Promise<Stamp> {
  let shop = 'MobiFlow';
  if (!window.location.pathname.startsWith('/platform')) {
    const t = useSession.getState().tenant;
    shopNames[t] ??= await api<{ name: string }>('/shop').then((s) => s.name).catch(() => '');
    shop = shopNames[t] || shop;
  }
  return { shop, lines: userLine() };
}

/* ── helpers ── */
const text = (v: unknown) => (v === null || v === undefined ? '' : String(v));
const esc = (v: unknown) => text(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
/** A value starting with = + - @ would run as a formula in Excel, so it is kept as text. */
const safe = (v: unknown) => { const s = text(v); return /^[=+\-@\t\r]/.test(s) && !/^-?[\d,.]+$/.test(s) ? `'${s}` : s; };
/** Columns holding amounts or counts: right aligned, and real numbers in Excel. IMEI, phone and codes stay text. */
const isAmount = (h: string) => /\b(total|amount|paid|received|due|cost|price|profit|balance|debit|credit|qty|sale|monthly|yearly)\b/i.test(h) && !/invoice|date|status|by$/i.test(h);
const number = /^-?\d{1,3}(,\d{3})*(\.\d+)?$|^-?\d+(\.\d+)?$/;
const fileName = (r: Report, ext: string) => `${r.file.replace(/[^\w\-]+/g, '-')}-${new Date().toISOString().slice(0, 10)}.${ext}`;

/** Title, info, table and footer as plain rows (used by CSV, Excel and Copy). */
function sheet(r: Report, s: Stamp) {
  const top: string[][] = [[s.shop], [r.title], ...(r.info ?? []).map(([k, v]) => [k, v])];
  const body = r.rows.map((row) => row.map(text));
  const bottom: string[][] = [...s.lines.map(([k, v]) => [k, v]), [NOTICE], [DEVELOPER]];
  return { top, head: r.head, body, bottom, all: [...top, [], r.head, ...body, [], ...bottom] };
}

/* ── CSV and Copy ── */
function csv(r: Report, s: Stamp) {
  const q = (v: string) => { const x = safe(v); return /[",\r\n]/.test(x) ? `"${x.replace(/"/g, '""')}"` : x; };
  const body = sheet(r, s).all.map((row) => row.map(q).join(',')).join('\r\n');
  save('\uFEFF' + body, fileName(r, 'csv'), 'text/csv;charset=utf-8;');
}

async function copy(r: Report, s: Stamp) {
  const value = sheet(r, s).all.map((row) => row.map((v) => safe(v).replace(/[\t\r\n]+/g, ' ')).join('\t')).join('\n');
  try {
    await navigator.clipboard.writeText(value);
  } catch {
    // plain http (office network) has no clipboard API
    const t = document.createElement('textarea');
    t.value = value; document.body.appendChild(t); t.select();
    const ok = document.execCommand('copy'); t.remove();
    if (!ok) throw new Error('Copy is blocked by the browser.');
  }
}

/* ── Excel (.xlsx, written by hand: a small zip of XML files) ── */
const crcTable = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
function crc32(data: Uint8Array) { let c = 0xffffffff; for (const b of data) c = crcTable[(c ^ b) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; }

function zip(files: [string, string][]) {
  const enc = new TextEncoder();
  const parts: Uint8Array<ArrayBuffer>[] = []; const central: Uint8Array<ArrayBuffer>[] = [];
  let offset = 0;
  const record = (size: number, fields: [number, number, 2 | 4][]) => {
    const b = new Uint8Array(size); const v = new DataView(b.buffer);
    for (const [at, value, len] of fields) { if (len === 2) v.setUint16(at, value, true); else v.setUint32(at, value, true); }
    return b;
  };
  for (const [path, content] of files) {
    const name = new Uint8Array(enc.encode(path)); const data = new Uint8Array(enc.encode(content)); const crc = crc32(data);
    const local = record(30, [[0, 0x04034b50, 4], [4, 20, 2], [6, 0x0800, 2], [12, 33, 2], [14, crc, 4], [18, data.length, 4], [22, data.length, 4], [26, name.length, 2]]);
    const dir = record(46, [[0, 0x02014b50, 4], [4, 20, 2], [6, 20, 2], [8, 0x0800, 2], [14, 33, 2], [16, crc, 4], [20, data.length, 4], [24, data.length, 4], [28, name.length, 2], [42, offset, 4]]);
    parts.push(local, name, data); central.push(dir, name);
    offset += local.length + name.length + data.length;
  }
  const size = central.reduce((n, p) => n + p.length, 0);
  const end = record(22, [[0, 0x06054b50, 4], [8, files.length, 2], [10, files.length, 2], [12, size, 4], [16, offset, 4]]);
  return new Blob([...parts, ...central, end], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
}

const column = (i: number): string => (i >= 26 ? column(Math.floor(i / 26) - 1) : '') + String.fromCharCode(65 + (i % 26));

function excel(r: Report, s: Stamp) {
  const { top, head, body, all } = sheet(r, s);
  const headAt = top.length + 1;
  const xml = (v: string) => esc(v.replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, ''));
  // styles: 0 normal, 1 title, 2 table heading, 3 table cell, 4 table number, 5 small footer
  const rowsXml = all.map((row, y) => {
    const inTable = y > headAt && y <= headAt + body.length;
    const cells = row.map((v, x) => {
      const ref = `${column(x)}${y + 1}`;
      if (inTable && isAmount(head[x]) && number.test(v)) return `<c r="${ref}" s="4"><v>${v.replace(/,/g, '')}</v></c>`;
      const style = y < 2 ? 1 : y === headAt ? 2 : inTable ? 3 : y > headAt + body.length ? 5 : 0;
      return `<c r="${ref}" s="${style}" t="inlineStr"><is><t xml:space="preserve">${xml(v)}</t></is></c>`;
    }).join('');
    return `<row r="${y + 1}">${cells}</row>`;
  }).join('');
  const widths = head.map((h, x) => Math.min(40, Math.max(h.length, ...body.map((b) => b[x]?.length ?? 0), x === 0 ? 14 : 8) + 2));
  const last = column(Math.max(head.length - 1, 1));
  // long footer and title lines spread across the table instead of stretching column A
  const merges = all.map((row, y) => (row.length === 1 && y !== headAt && !(y > headAt && y <= headAt + body.length) ? `<mergeCell ref="A${y + 1}:${last}${y + 1}"/>` : '')).filter(Boolean);
  const sheetName = xml(r.title.replace(/[\\/?*[\]:]/g, ' ').slice(0, 31));
  const ns = 'http://schemas.openxmlformats.org';
  const decl = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
  const thin = '<left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/>';
  save(zip([
    ['[Content_Types].xml', `${decl}<Types xmlns="${ns}/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>`],
    ['_rels/.rels', `${decl}<Relationships xmlns="${ns}/package/2006/relationships"><Relationship Id="rId1" Type="${ns}/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>`],
    ['xl/workbook.xml', `${decl}<workbook xmlns="${ns}/spreadsheetml/2006/main" xmlns:r="${ns}/officeDocument/2006/relationships"><sheets><sheet name="${sheetName}" sheetId="1" r:id="rId1"/></sheets></workbook>`],
    ['xl/_rels/workbook.xml.rels', `${decl}<Relationships xmlns="${ns}/package/2006/relationships"><Relationship Id="rId1" Type="${ns}/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="${ns}/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>`],
    ['xl/styles.xml', `${decl}<styleSheet xmlns="${ns}/spreadsheetml/2006/main"><fonts count="4"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="13"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><i/><sz val="8"/><color rgb="FF666666"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>${thin}</border></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="6"><xf/><xf fontId="1" applyFont="1"/><xf fontId="2" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1"/><xf borderId="1" applyBorder="1"/><xf numFmtId="4" borderId="1" applyNumberFormat="1" applyBorder="1"/><xf fontId="3" applyFont="1"/></cellXfs></styleSheet>`],
    ['xl/worksheets/sheet1.xml', `${decl}<worksheet xmlns="${ns}/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><cols>${widths.map((w, i) => `<col min="${i + 1}" max="${i + 1}" width="${w}" customWidth="1"/>`).join('')}</cols><sheetData>${rowsXml}</sheetData>${merges.length ? `<mergeCells count="${merges.length}">${merges.join('')}</mergeCells>` : ''}<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToHeight="0"/></worksheet>`],
  ]), fileName(r, 'xlsx'), '');
}

/* ── Print (own hidden frame, so the app's sidebar and dark theme never reach the paper) ── */
export function printHtml(r: Report, s: Stamp) {
  const right = (i: number) => (isAmount(r.head[i]) ? ' class="n"' : '');
  return `<!doctype html><html><head><meta charset="utf-8"><title>${esc(r.title)}</title><style>
@page{size:A4 ${r.head.length > 6 ? 'landscape' : 'portrait'};margin:8mm}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;font:9px/1.3 "Segoe UI",Arial,sans-serif;color:#000}
header{display:flex;justify-content:space-between;align-items:flex-end;border-bottom:1.5px solid #1e293b;padding-bottom:3px}
h1{margin:0;font-size:15px}.shop{font-size:11px;font-weight:700}
.info{display:flex;flex-wrap:wrap;gap:2px 14px;margin:4px 0}
table{width:100%;border-collapse:collapse;margin-top:4px}
th,td{border:1px solid #bbb;padding:2px 4px;text-align:left;vertical-align:top;overflow-wrap:anywhere}
th{background:#1e293b;color:#fff;font-weight:600}tr{page-break-inside:avoid}tbody tr:nth-child(even){background:#f4f6f8}.n{text-align:right}
footer{display:flex;justify-content:space-between;gap:12px;margin-top:8px;border-top:1px solid #999;padding-top:3px;page-break-inside:avoid}
.side{text-align:right;font-size:7.5px;color:#555}
</style></head><body>
<header><h1>${esc(r.title)}</h1><div class="shop">${esc(s.shop)}</div></header>
<div class="info">${(r.info ?? []).map(([k, v]) => `<span><b>${esc(k)}:</b> ${esc(v)}</span>`).join('')}</div>
<table><thead><tr>${r.head.map((h, i) => `<th${right(i)}>${esc(h)}</th>`).join('')}</tr></thead>
<tbody>${r.rows.map((row) => `<tr>${row.map((v, i) => `<td dir="auto"${right(i)}>${esc(v)}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${r.head.length}">No records.</td></tr>`}</tbody></table>
<footer><div>${s.lines.map(([k, v]) => `<b>${esc(k)}:</b> ${esc(v)}`).join(' &nbsp;|&nbsp; ')}</div><div class="side">${esc(NOTICE)}<br>${esc(DEVELOPER)}</div></footer>
</body></html>`;
}

function print(r: Report, s: Stamp) {
  const f = document.createElement('iframe');
  f.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
  f.onload = () => {
    const w = f.contentWindow!;
    w.addEventListener('afterprint', () => f.remove(), { once: true });
    w.focus(); w.print();
  };
  f.srcdoc = printHtml(r, s);
  document.body.appendChild(f);
}

export async function runReport(kind: ReportKind, r: Report) {
  const s = await stamp();
  // PDF goes through the print dialog ("Save as PDF"): the browser draws the text, so Urdu and Arabic come out right.
  const run = { csv, excel, pdf: print, print, copy }[kind];
  await run(r, s);
}

const LABELS: Record<string, string> = { imei: 'IMEI', invoice_no: 'Invoice no', entry_no: 'Entry no', qty: 'Qty' };
export const label = (key: string) => LABELS[key] ?? key.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

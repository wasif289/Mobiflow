// lib/export.ts
export type ExportCol = { key: string; label: string };

/** Row ko plain object me convert karo (cell function ho to uska text lo) */
export function rowToObject<T>(
  row: T,
  cols: ExportCol[],
): Record<string, string> {
  const out: Record<string, string> = {};
  const r = row as Record<string, unknown>;
  for (const c of cols) {
    const v = r[c.key];
    out[c.label] = v == null ? "" : String(v);
  }
  return out;
}

function escapeCsv(v: string) {
  if (/[",\n\r]/.test(v)) return `"${v.replace(/"/g, '""')}"`;
  return v;
}

/** CSV string banao (Excel-friendly BOM ke saath) */
export function buildCsv<T>(rows: T[], cols: ExportCol[]): string {
  const header = cols.map((c) => escapeCsv(c.label)).join(",");
  const body = rows
    .map((r) => {
      const o = rowToObject(r, cols);
      return cols.map((c) => escapeCsv(o[c.label] ?? "")).join(",");
    })
    .join("\r\n");
  return "\uFEFF" + header + "\r\n" + body; // BOM => Excel UTF-8 sahi kholta hai
}

/** Browser download (blob se) */
export function downloadBlob(
  content: BlobPart,
  filename: string,
  mime: string,
) {
  const blob =
    content instanceof Blob ? content : new Blob([content], { type: mime });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function exportCsv<T>(rows: T[], cols: ExportCol[], name: string) {
  downloadBlob(buildCsv(rows, cols), `${name}.csv`, "text/csv;charset=utf-8;");
}

/** Excel: CSV ko .xls naam se bhejo — Excel seedha khol leta hai (no lib) */
export function exportExcel<T>(rows: T[], cols: ExportCol[], name: string) {
  const csv = buildCsv(rows, cols);
  // HTML table trick behtar hai .xls ke liye:
  const esc = (s: string) =>
    s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  const head = cols.map((c) => `<th>${esc(c.label)}</th>`).join("");
  const body = rows
    .map((r) => {
      const o = rowToObject(r, cols);
      return (
        "<tr>" +
        cols.map((c) => `<td>${esc(o[c.label] ?? "")}</td>`).join("") +
        "</tr>"
      );
    })
    .join("");
  const html = `<html><head><meta charset="utf-8"></head><body><table border="1"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></body></html>`;
  downloadBlob(html, `${name}.xls`, "application/vnd.ms-excel;charset=utf-8;");
}

/** Parse CSV text (RFC 4180: quotes, commas and line breaks inside cells; a leading BOM is ignored). */
export function parseCsv(text: string): string[][] {
  const t = text.replace(/^\uFEFF/, "");
  const out: string[][] = [];
  let row: string[] = [];
  let cur = "";
  let quoted = false;
  for (let i = 0; i < t.length; i++) {
    const c = t[i];
    if (quoted) {
      if (c !== '"') cur += c;
      else if (t[i + 1] === '"') {
        cur += '"';
        i++;
      } else quoted = false;
    } else if (c === '"') quoted = true;
    else if (c === ",") {
      row.push(cur);
      cur = "";
    } else if (c === "\n" || c === "\r") {
      if (c === "\r" && t[i + 1] === "\n") i++;
      row.push(cur);
      out.push(row);
      row = [];
      cur = "";
    } else cur += c;
  }
  if (cur !== "" || row.length) out.push([...row, cur]);
  return out.filter((r) => !(r.length === 1 && r[0] === ""));
}

/**
 * "PDF" export: a clean print view of the table in a hidden frame, opened in the print dialog (choose "Save as PDF").
 * The browser draws the text, so any script (Urdu, Arabic ...) comes out right, which a built-in PDF font cannot do.
 */
export function printTable(title: string, head: string[], rows: string[][]) {
  const esc = (s: string) =>
    s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  const html = `<!doctype html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>
@page{size:A4 landscape;margin:12mm}
body{font:11px/1.35 system-ui,sans-serif;color:#111;margin:0}
h1{font-size:16px;margin:0 0 2px}p{margin:0 0 8px;color:#555}
table{border-collapse:collapse;width:100%}
th,td{border:1px solid #bbb;padding:3px 6px;text-align:start;vertical-align:top}
th{background:#1e293b;color:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact}
tbody tr:nth-child(even) td{background:#f4f4f5;-webkit-print-color-adjust:exact;print-color-adjust:exact}
thead{display:table-header-group}tr{break-inside:avoid}
</style></head><body><h1>${esc(title)}</h1><p>${rows.length} rows · ${esc(new Date().toLocaleString())}</p>
<table><thead><tr>${head.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead><tbody>${rows
    .map((r) => `<tr>${r.map((c) => `<td dir="auto">${esc(c)}</td>`).join("")}</tr>`)
    .join("")}</tbody></table></body></html>`;
  const f = document.createElement("iframe");
  f.style.cssText =
    "position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden";
  f.onload = () => {
    f.contentWindow?.focus();
    f.contentWindow?.print();
    setTimeout(() => f.remove(), 60_000);
  };
  f.srcdoc = html;
  document.body.appendChild(f);
}

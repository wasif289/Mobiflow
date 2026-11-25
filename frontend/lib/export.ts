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

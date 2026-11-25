// lib/export-pdf.ts
import jsPDF from "jspdf";
import autoTable from "jspdf-autotable";
import type { ExportCol } from "./export";
import { rowToObject } from "./export";

export function exportPdf<T>(
  rows: T[],
  cols: ExportCol[],
  name: string,
  title?: string,
) {
  const doc = new jsPDF({ orientation: "landscape", unit: "pt", format: "a4" });

  if (title) {
    doc.setFontSize(14);
    doc.text(title, 40, 40);
  }

  const head = [cols.map((c) => c.label)];
  const body = rows.map((r) => {
    const o = rowToObject(r, cols);
    return cols.map((c) => o[c.label] ?? "");
  });

  autoTable(doc, {
    head,
    body,
    startY: title ? 60 : 40,
    styles: { fontSize: 8, cellPadding: 4 },
    headStyles: { fillColor: [30, 41, 59] },
    margin: { left: 30, right: 30 },
  });

  doc.save(`${name}.pdf`);
}

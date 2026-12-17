"use client";
import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { api, ApiError } from "@/lib/api";
import { Pencil } from "lucide-react";
import { useCan } from "@/lib/can";
import EditHistory, { type Edit } from "./EditHistory";
import ExportBar from "./ExportBar";
import PrintFooter from "./PrintFooter";

type Item = {
  imei: string;
  model: string;
  price?: string;
  cost?: string;
  status?: string;
  returned?: boolean;
};
type Doc = {
  invoice_no: string;
  supplier?: string;
  customer?: string | null;
  total: string;
  paid?: string;
  received?: string;
  due: string;
  purchase_date?: string;
  sale_date?: string;
  items: Item[];
  history?: Edit[];
};
const fmt = (v?: string) =>
  v === undefined ? "—" : Number(v).toLocaleString("en-PK");

export default function DocDetail({
  kind,
  id,
}: {
  kind: "purchase" | "sale";
  id: string;
}) {
  const can = useCan();
  const canReturn = can("returns.create");
  const canEdit = can(kind === "purchase" ? "purchases.edit" : "sales.edit");
  const [doc, setDoc] = useState<Doc | null>(null);
  const [picked, setPicked] = useState<Set<string>>(new Set());
  const [reason, setReason] = useState("");
  const [error, setError] = useState<ApiError | string | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const base = kind === "purchase" ? "/purchases" : "/sales";

  const load = useCallback(() => {
    api<Doc>(`${base}/${id}`)
      .then(setDoc)
      .catch((e) => setError(e instanceof ApiError ? e : "Failed to load."));
  }, [base, id]);
  useEffect(load, [load]);

  // /sales/{id}?print=1 (Save & print) opens the print dialog once the invoice has loaded
  useEffect(() => {
    if (doc && new URLSearchParams(window.location.search).get("print") === "1")
      setTimeout(() => window.print(), 300);
  }, [doc]);

  const returnable = (i: Item) =>
    kind === "purchase" ? i.status === "in_stock" : !i.returned;
  const label = (i: Item) =>
    kind === "purchase"
      ? (i.status ?? "").replace(/_/g, " ")
      : i.returned
        ? "returned"
        : "sold";
  const toggle = (imei: string) =>
    setPicked((p) => {
      const n = new Set(p);
      n.has(imei) ? n.delete(imei) : n.add(imei);
      return n;
    });

  async function submit() {
    setBusy(true);
    setError(null);
    setDone(null);
    try {
      const r = await api<{
        return_no: string;
        total: string;
        refund?: string;
      }>(`${base}/${id}/returns`, {
        method: "POST",
        body: JSON.stringify({
          imeis: [...picked],
          reason,
          return_date: new Date().toISOString().slice(0, 10),
        }),
      });
      setDone(
        `Return ${r.return_no} saved (${fmt(r.total)}).${r.refund === "cash" ? " Walk-in sale: give the customer cash back." : ""}`,
      );
      setPicked(new Set());
      setReason("");
      load();
    } catch (e) {
      setError(e instanceof ApiError ? e : "Could not save the return.");
    } finally {
      setBusy(false);
    }
  }

  const report = () => ({
    title: `${kind === "sale" ? "Sale" : "Purchase"} ${doc?.invoice_no ?? ""}`,
    file: `${kind}-${doc?.invoice_no ?? id}`,
    info: [
      [kind === "sale" ? "Customer" : "Supplier", doc?.supplier ?? doc?.customer ?? "Walk-in"],
      ["Date", doc?.purchase_date ?? doc?.sale_date ?? ""],
      ["Total", fmt(doc?.total)],
      [kind === "purchase" ? "Paid" : "Received", fmt(doc?.paid ?? doc?.received)],
      ["Due", fmt(doc?.due)],
    ] as [string, string][],
    head: ["IMEI", "Mobile", kind === "sale" ? "Price" : "Cost", "Status"],
    rows: (doc?.items ?? []).map((i) => [i.imei, i.model, fmt(i.cost ?? i.price), label(i)]),
  });

  const imeiErrors =
    error instanceof ApiError ? error.problem.errors?.imei : undefined;
  const input =
    "rounded-lg border border-border bg-bg px-3 py-2 text-sm outline-none focus:border-primary";
  return (
    <div id="print-area" className="space-y-2">
      <div className="no-print flex items-center">
        <Link href={base} className="text-sm text-muted">
          ← {kind === "purchase" ? "Purchases" : "Sales"}
        </Link>
        {canEdit && doc && (
          <Link
            href={`${base}/${id}/edit`}
            className="ml-auto flex h-9 items-center gap-1.5 rounded-lg border border-border px-3 text-sm hover:bg-bg"
          >
            <Pencil size={14} /> Edit
          </Link>
        )}
      </div>
      {doc && (
        <div className="rounded-xl border border-border bg-card p-2">
          <div className="flex flex-wrap items-baseline gap-x-6 gap-y-1">
            <h1 className="text-base font-bold">{doc.invoice_no}</h1>
            <span className="text-sm text-muted">
              {doc.purchase_date ?? doc.sale_date} ·{" "}
              {doc.supplier ?? doc.customer ?? "Walk-in"}
            </span>
            <span className="ml-auto text-sm">
              Total <b>{fmt(doc.total)}</b> ·{" "}
              {kind === "purchase" ? "Paid" : "Received"}{" "}
              <b className="text-success">{fmt(doc.paid ?? doc.received)}</b> ·
              Due <b>{fmt(doc.due)}</b>
            </span>
          </div>
        </div>
      )}
      {doc && <ExportBar get={report} />}
      {done && (
        <div
          role="status"
          className="no-print rounded-lg border border-success/40 bg-success/10 p-3 text-sm text-success"
        >
          {done}
        </div>
      )}
      {error && (
        <div
          role="alert"
          className="rounded-lg border border-danger/40 bg-danger/10 p-3 text-sm text-danger"
        >
          {typeof error === "string" ? error : error.message}
          {imeiErrors && (
            <ul className="mt-1 list-disc pl-5 text-xs">
              {imeiErrors.map((m) => (
                <li key={m}>{m}</li>
              ))}
            </ul>
          )}
        </div>
      )}
      <div className="rounded-xl border border-border bg-card">
        {!doc && !error && <p className="p-4 text-sm text-muted">Loading…</p>}
        {doc?.items.map((i) => (
          <label
            key={i.imei}
            className="flex items-center gap-3 border-b border-border px-2 py-1 last:border-0"
          >
            {canReturn && (
              <input
                type="checkbox"
                disabled={!returnable(i)}
                checked={picked.has(i.imei)}
                onChange={() => toggle(i.imei)}
                aria-label={`Return ${i.imei}`}
              />
            )}
            <span className="w-40 text-sm font-medium">{i.imei}</span>
            <span className="flex-1 text-sm text-muted">{i.model}</span>
            <span className="text-sm">{fmt(i.cost ?? i.price)}</span>
            <span
              className={`w-36 text-right text-xs ${returnable(i) ? "text-success" : "text-muted"}`}
            >
              {label(i)}
            </span>
          </label>
        ))}
      </div>
      <EditHistory items={doc?.history} />
      <PrintFooter />
      {canReturn && doc && (
        <div className="no-print flex flex-wrap gap-2">
          <input
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            placeholder="Reason for return"
            className={`${input} min-w-56 flex-1`}
          />
          <button
            disabled={busy || picked.size === 0 || !reason.trim()}
            onClick={submit}
            className="rounded-lg bg-primary px-5 py-2 text-sm font-semibold text-white disabled:opacity-50"
          >
            {busy
              ? "Saving…"
              : `Return ${picked.size || ""} phone${picked.size === 1 ? "" : "s"}`}
          </button>
        </div>
      )}
    </div>
  );
}

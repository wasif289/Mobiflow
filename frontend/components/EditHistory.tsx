export type Edit = { at: string; by: string | null; changes: string[] };

/** Who changed a purchase or sale after it was saved, and what they changed (owner/admin only: the API sends nothing to staff). */
export default function EditHistory({ items }: { items?: Edit[] }) {
  if (!items?.length) return null;
  return (
    <div className="no-print rounded-xl border border-border bg-card">
      <h3 className="border-b border-border px-4 py-3 text-sm font-semibold">
        Edit history <span className="font-normal text-muted">({items.length})</span>
      </h3>
      {items.map((e, i) => (
        <div key={i} className="border-b border-border px-4 py-2 text-sm last:border-0">
          <div className="text-xs text-muted">
            {e.at.slice(0, 16).replace("T", " ")} · {e.by ?? "—"}
          </div>
          <ul className="mt-1 list-disc pl-5">
            {e.changes.map((c, j) => (
              <li key={j}>{c}</li>
            ))}
          </ul>
        </div>
      ))}
    </div>
  );
}

<?php
declare(strict_types=1);

namespace App\Shared\Application;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** Audit trail of purchase / sale edits. Call inside the editing transaction. */
final class DocumentEdits
{
    public function __construct(private readonly TenantContext $ctx) {}

    /** @param list<string> $changes */
    public function record(string $type, int $docId, string $invoice, int $branchId, int $userId, array $changes): void
    {
        DB::table('document_edits')->insert([
            'tenant_id' => $this->ctx->tenantId(), 'branch_id' => $branchId, 'doc_type' => $type, 'doc_id' => $docId,
            'invoice_no' => $invoice, 'edited_by' => $userId, 'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @return list<array{at:string,by:?string,changes:list<string>}> newest first */
    public function history(string $type, int $docId, int $limit = 20): array
    {
        return DB::table('document_edits as e')->leftJoin('users as u', 'u.id', '=', 'e.edited_by')
            ->where('e.tenant_id', $this->ctx->tenantId())->where('e.doc_type', $type)->where('e.doc_id', $docId)
            ->orderByDesc('e.id')->limit($limit)->get(['e.created_at', 'e.changes', 'u.name as by'])
            ->map(fn ($r) => ['at' => (string) $r->created_at, 'by' => $r->by, 'changes' => json_decode((string) $r->changes, true) ?: []])
            ->all();
    }
}

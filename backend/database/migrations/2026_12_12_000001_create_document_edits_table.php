<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/** One row per edit of a purchase or sale: who changed what, and when. Append-only, like the ledger. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->string('doc_type', 10); // purchase | sale
            $t->unsignedBigInteger('doc_id');
            $t->string('invoice_no', 40);
            $t->foreignId('edited_by')->constrained('users')->restrictOnDelete();
            $t->jsonb('changes'); // list of human readable lines
            $t->timestamp('created_at')->useCurrent();
            $t->index(['tenant_id', 'doc_type', 'doc_id', 'id']);
        });
        DB::statement("ALTER TABLE document_edits ADD CONSTRAINT document_edits_type_chk CHECK (doc_type IN ('purchase','sale'))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION document_edits_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'document_edits is append-only';
            END;
            $$ LANGUAGE plpgsql;
        SQL);
        DB::unprepared('DROP TRIGGER IF EXISTS document_edits_no_change ON document_edits');
        DB::unprepared('CREATE TRIGGER document_edits_no_change BEFORE UPDATE OR DELETE ON document_edits FOR EACH ROW EXECUTE FUNCTION document_edits_append_only()');

        $cond = "tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint";
        DB::statement('ALTER TABLE document_edits ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE document_edits FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON document_edits USING ({$cond}) WITH CHECK ({$cond})");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS document_edits_no_change ON document_edits');
        Schema::dropIfExists('document_edits');
        DB::unprepared('DROP FUNCTION IF EXISTS document_edits_append_only()');
    }
};

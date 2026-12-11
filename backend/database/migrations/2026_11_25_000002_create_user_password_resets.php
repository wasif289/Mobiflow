<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Forgot password" links for shop users. Only a hash of the link's secret is stored; each link works once, for 60 minutes. */
return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS user_password_resets (
                user_id bigint PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                tenant_id bigint NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
                token_hash char(64) NOT NULL UNIQUE,
                expires_at timestamptz NOT NULL,
                created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS user_password_resets');
    }
};

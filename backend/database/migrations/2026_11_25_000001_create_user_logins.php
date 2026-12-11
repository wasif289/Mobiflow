<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sign in with just email (or username) + password, no shop code.
 *
 * `users` is locked per shop by row-level security, so at sign-in we don't know
 * which shop to look in. `user_logins` is a small directory (no RLS) saying
 * which shop each login belongs to. A trigger on `users` keeps it in sync on
 * every insert, update and delete; nothing in PHP has to remember to update it.
 * An email can belong to only one user across all shops.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS user_logins (
                user_id bigint PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                tenant_id bigint NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
                email varchar(255) NULL,
                username varchar(50) NOT NULL
            )
            SQL);
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS user_logins_email_uq ON user_logins (email) WHERE email IS NOT NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS user_logins_username_idx ON user_logins (lower(username))');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION mf_sync_user_login() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE e varchar;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    DELETE FROM user_logins WHERE user_id = OLD.id;
                    RETURN OLD;
                END IF;
                e := NULLIF(lower(btrim(NEW.email)), '');
                -- the app checks this first; here only as a safety net for old duplicate data
                IF e IS NOT NULL AND EXISTS (SELECT 1 FROM user_logins WHERE email = e AND user_id <> NEW.id) THEN
                    e := NULL;
                END IF;
                INSERT INTO user_logins (user_id, tenant_id, email, username)
                VALUES (NEW.id, NEW.tenant_id, e, NEW.username)
                ON CONFLICT (user_id) DO UPDATE
                    SET tenant_id = EXCLUDED.tenant_id, email = EXCLUDED.email, username = EXCLUDED.username;
                RETURN NEW;
            END $$;
            DROP TRIGGER IF EXISTS users_sync_login ON users;
            CREATE TRIGGER users_sync_login AFTER INSERT OR UPDATE OF email, username, tenant_id OR DELETE ON users
                FOR EACH ROW EXECUTE FUNCTION mf_sync_user_login();
            SQL);

        // Existing users, shop by shop (users is under RLS). If two shops used the same email,
        // the first keeps it; the other can still sign in with their username.
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            DB::select("SELECT set_config('app.tenant_id', ?, false)", [(string) $tenantId]);
            foreach (DB::table('users')->orderBy('id')->get(['id', 'tenant_id', 'email', 'username']) as $u) {
                $email = strtolower(trim((string) $u->email)) ?: null;
                if ($email && DB::table('user_logins')->where('email', $email)->where('user_id', '!=', $u->id)->exists()) {
                    $email = null;
                }
                DB::table('user_logins')->upsert([['user_id' => $u->id, 'tenant_id' => $u->tenant_id, 'email' => $email, 'username' => $u->username]], ['user_id'], ['tenant_id', 'email', 'username']);
            }
        }
        DB::select("SELECT set_config('app.tenant_id', '', false)");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS users_sync_login ON users; DROP FUNCTION IF EXISTS mf_sync_user_login();');
        DB::statement('DROP TABLE IF EXISTS user_logins');
    }
};

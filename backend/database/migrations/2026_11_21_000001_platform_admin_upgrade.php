<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Super admin, the full version: two-step sign-in, several admins that can be
 * switched off, a log of every admin action, and the legal pages a payment
 * gateway (Safepay) asks to see on the website.
 * Platform tables: deliberately NOT under tenant RLS.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('super_admins', function (Blueprint $t) {
            $t->boolean('is_active')->default(true);
            $t->text('two_factor_secret')->nullable();          // encrypted
            $t->timestampTz('two_factor_confirmed_at')->nullable();
            $t->timestampTz('last_login_at')->nullable();
        });

        Schema::create('platform_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('super_admin_id')->nullable()->constrained('super_admins')->nullOnDelete();
            $t->string('action', 60);
            $t->string('target_type', 30)->nullable();
            $t->unsignedBigInteger('target_id')->nullable();
            $t->string('summary', 300);
            $t->jsonb('details')->default('{}');
            $t->string('ip', 45)->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->index('created_at');
            $t->index(['target_type', 'target_id']);
        });

        Schema::create('legal_pages', function (Blueprint $t) {
            $t->string('slug', 20)->primary();
            $t->string('title', 120);
            $t->text('body');
            $t->timestampTz('updated_at')->nullable();
        });

        foreach ([
            ['terms', 'Terms of Service'],
            ['privacy', 'Privacy Policy'],
            ['refund', 'Refund & Cancellation Policy'],
        ] as [$slug, $title]) {
            DB::table('legal_pages')->insertOrIgnore(['slug' => $slug, 'title' => $title, 'body' => '', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_pages');
        Schema::dropIfExists('platform_audit_logs');
        Schema::table('super_admins', fn (Blueprint $t) => $t->dropColumn(['is_active', 'two_factor_secret', 'two_factor_confirmed_at', 'last_login_at']));
    }
};

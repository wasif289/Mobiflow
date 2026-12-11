<?php
declare(strict_types=1);

namespace App\Modules\Platform\Application;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\{DB, Log, Mail};

/** Emails to a shop's owners: payment receipts and "your plan ends soon". Quietly skipped when email is not set up. */
final class Notifier
{
    public function __construct(private readonly TenantContext $ctx) {}

    /** @param list<string> $lines */
    public function shopOwners(int $tenantId, string $subject, array $lines): int
    {
        if (! MailSettings::apply() && ! app()->environment('testing')) {
            return 0;
        }

        // users is under row-level security: read it as that shop.
        $before = $this->ctx->tenantId();
        $this->ctx->set($tenantId);
        try {
            $emails = DB::table('users')->whereIn('role', ['owner', 'admin'])->where('is_active', true)->whereNotNull('email')->pluck('email')->filter()->unique()->values();
        } finally {
            $before ? $this->ctx->set($before) : $this->ctx->clear();
        }

        $product = (string) Settings::get('product_name');
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#222;line-height:1.5">'
            . implode('', array_map(fn ($l) => '<p>' . e($l) . '</p>', $lines))
            . '<p style="color:#888;font-size:12px">' . e($product) . '</p></div>';

        $sent = 0;
        foreach ($emails as $email) {
            try {
                Mail::html($html, fn ($m) => $m->to($email)->subject("{$product}: {$subject}"));
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('Could not email a shop owner', ['tenant' => $tenantId, 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }
}

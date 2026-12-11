<?php
declare(strict_types=1);

namespace App\Shared\Tenancy;

use App\Shared\Exceptions\AppException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Runs BEFORE auth: resolves the shop from X-Tenant header (or subdomain) so Sanctum can load the user under RLS. */
final class IdentifyTenant
{
    public function __construct(private readonly TenantContext $ctx) {}

    public function handle(Request $request, Closure $next)
    {
        // The shop comes from the X-Tenant header; without it, from the signed-in user's token (sign-in needs no shop code any more).
        $slug = $request->header('X-Tenant');
        $fromToken = $slug ? null : \App\Modules\Identity\Application\LoginDirectory::tenantForToken($request->bearerToken());
        $tenant = ($fromToken !== null
            ? DB::table('tenants')->where('id', $fromToken)
            : DB::table('tenants')->where('slug', strtolower((string) ($slug ?: explode('.', $request->getHost())[0]))))
            ->whereNull('deleted_at')->first()
            ?? throw new AppException(404, 'TENANT_NOT_FOUND', 'Shop not found. Please sign in again.');

        if (! $request->is('api/v1/billing*') && ($tenant->status === 'cancelled' || ($tenant->status === 'suspended' && ! $request->isMethodSafe()))) {
            throw new AppException(402, 'SUBSCRIPTION_INACTIVE', 'This subscription is not active. Renew it to continue.');
        }

        $this->ctx->set((int) $tenant->id);
        return $next($request);
    }

    public function terminate(): void
    {
        $this->ctx->clear();
    }
}

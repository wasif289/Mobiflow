<?php
declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Sales\Infrastructure\Models\Sale;
use App\Shared\Exceptions\AppException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** What may and may not change on a sale that has already been saved. */
final class SaleEditRules
{
    /** Received against this invoice through vouchers (separate from what was received when the sale was made). */
    public static function voucherReceived(TenantContext $ctx, int $saleId): int
    {
        return (int) DB::table('vouchers')->where('tenant_id', $ctx->tenantId())->where('sale_id', $saleId)->sum('amount_minor');
    }

    /** sale_item ids that were returned by the customer. Those lines are frozen. */
    public static function returnedItemIds(int $saleId): \Illuminate\Support\Collection
    {
        return DB::table('sale_return_items as r')->join('sale_items as i', 'i.id', '=', 'r.sale_item_id')
            ->where('i.sale_id', $saleId)->pluck('r.sale_item_id')->flip();
    }

    /** The customer can only change while no voucher or return has been posted against the current one. */
    public static function customerLocked(TenantContext $ctx, int $saleId): bool
    {
        return self::voucherReceived($ctx, $saleId) > 0 || DB::table('sale_returns')->where('sale_id', $saleId)->exists();
    }

    public static function assertEditableHere(Sale $s, ?int $branchId): void
    {
        $branchId !== null || throw new AppException(422, 'BRANCH_REQUIRED', 'Select a branch first.');
        (int) $s->branch_id === $branchId
            || throw new AppException(409, 'OTHER_BRANCH', 'This sale belongs to another branch. Switch to that branch to edit it.');
    }
}

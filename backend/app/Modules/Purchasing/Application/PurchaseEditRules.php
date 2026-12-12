<?php
declare(strict_types=1);

namespace App\Modules\Purchasing\Application;

use App\Modules\Purchasing\Infrastructure\Models\Purchase;
use App\Shared\Exceptions\AppException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What may and may not change on a purchase that has already been saved. */
final class PurchaseEditRules
{
    /**
     * A phone is locked once it has a history that its cost or identity would falsify: it was sold (its sale froze this cost),
     * returned, is in transit, was ever transferred, or sits in another branch. Locked phones are read-only.
     *
     * @param Collection<int|string,\App\Modules\Inventory\Infrastructure\Models\StockItem> $stock
     * @return array<int,string> stock item id => reason
     */
    public static function locks(Purchase $p, Collection $stock): array
    {
        $ids = $stock->pluck('id')->all();
        $sold = $ids ? DB::table('sale_items')->whereIn('stock_item_id', $ids)->pluck('stock_item_id')->flip() : collect();
        $moved = $ids ? DB::table('stock_transfer_items')->whereIn('stock_item_id', $ids)->pluck('stock_item_id')->flip() : collect();

        $out = [];
        foreach ($stock as $s) {
            $reason = match (true) {
                $s->status === 'sold' => 'Sold',
                $s->status === 'returned_to_supplier' => 'Returned to supplier',
                $s->status === 'in_transit' => 'In transit',
                $sold->has($s->id) => 'Has sale history',
                $moved->has($s->id) => 'Has transfer history',
                (int) $s->branch_id !== (int) $p->branch_id => 'In another branch',
                default => null,
            };
            $reason !== null && $out[(int) $s->id] = $reason;
        }
        return $out;
    }

    /** Paid against this bill through vouchers (separate from what was paid when the bill was made). */
    public static function voucherPaid(TenantContext $ctx, int $purchaseId): int
    {
        return (int) DB::table('vouchers')->where('tenant_id', $ctx->tenantId())->where('purchase_id', $purchaseId)->sum('amount_minor');
    }

    /** Supplier can only change while nothing else has been posted to that supplier for this bill. */
    public static function supplierLocked(TenantContext $ctx, int $purchaseId): bool
    {
        return self::voucherPaid($ctx, $purchaseId) > 0 || DB::table('purchase_returns')->where('purchase_id', $purchaseId)->exists();
    }

    public static function assertEditableHere(Purchase $p, ?int $branchId): void
    {
        $branchId !== null || throw new AppException(422, 'BRANCH_REQUIRED', 'Select a branch first.');
        (int) $p->branch_id === $branchId
            || throw new AppException(409, 'OTHER_BRANCH', 'This purchase belongs to another branch. Switch to that branch to edit it.');
    }
}

<?php
declare(strict_types=1);

namespace App\Modules\Purchasing\Application;

use App\Modules\Inventory\Infrastructure\Models\StockItem;
use App\Modules\Purchasing\Infrastructure\Models\Purchase;
use App\Shared\Domain\Money;
use App\Shared\Tenancy\TenantContext;

/** Everything the edit form needs to open a saved purchase. */
final class PurchaseEditData
{
    public function __construct(private readonly TenantContext $ctx) {}

    public function __invoke(int $id): array
    {
        $p = Purchase::findOrFail($id);
        PurchaseEditRules::assertEditableHere($p, $this->ctx->branchId());

        $stock = StockItem::with('deviceModel.brand')->where('purchase_id', $p->id)->orderBy('id')->get();
        $locks = PurchaseEditRules::locks($p, $stock);
        $voucherPaid = PurchaseEditRules::voucherPaid($this->ctx, $p->id);

        return [
            'id' => $p->id, 'invoice_no' => $p->invoice_no, 'supplier_id' => $p->supplier_id,
            'purchase_date' => $p->purchase_date->toDateString(), 'note' => $p->note, 'version' => (string) $p->updated_at?->toIso8601String(),
            'total' => Money::ofMinor($p->total_minor)->toDecimal(),
            'paid' => Money::ofMinor($p->paid_minor - $voucherPaid)->toDecimal(),       // paid when the bill was made
            'voucher_paid' => Money::ofMinor($voucherPaid)->toDecimal(),                // paid later by vouchers (not editable here)
            'supplier_locked' => PurchaseEditRules::supplierLocked($this->ctx, $p->id),
            'items' => $stock->map(fn (StockItem $s) => [
                'imei' => $s->imei, 'device_model_id' => $s->device_model_id, 'device' => $s->deviceModel->brand->name . ' ' . $s->deviceModel->name,
                'variant_id' => $s->variant_id, 'color_id' => $s->color_id, 'cost' => Money::ofMinor($s->cost_minor)->toDecimal(),
                'locked' => isset($locks[$s->id]), 'lock_reason' => $locks[$s->id] ?? null,
            ])->values()->all(),
        ];
    }
}

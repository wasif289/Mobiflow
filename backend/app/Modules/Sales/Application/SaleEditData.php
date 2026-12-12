<?php
declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Sales\Infrastructure\Models\Sale;
use App\Shared\Domain\Money;
use App\Shared\Tenancy\TenantContext;

/** Everything the edit form needs to open a saved sale. Cost is only included for owners/admins, like everywhere else. */
final class SaleEditData
{
    public function __construct(private readonly TenantContext $ctx) {}

    public function __invoke(int $id, bool $seesCost): array
    {
        $s = Sale::with(['items.stockItem.deviceModel.brand', 'items.stockItem.variant:id,name', 'items.stockItem.color:id,name'])->findOrFail($id);
        SaleEditRules::assertEditableHere($s, $this->ctx->branchId());

        $returned = SaleEditRules::returnedItemIds($s->id);
        $voucherReceived = SaleEditRules::voucherReceived($this->ctx, $s->id);

        return [
            'id' => $s->id, 'invoice_no' => $s->invoice_no, 'customer_id' => $s->customer_id,
            'sale_date' => $s->sale_date->toDateString(), 'note' => $s->note, 'version' => (string) $s->updated_at?->toIso8601String(),
            'total' => Money::ofMinor($s->total_minor)->toDecimal(),
            'received' => Money::ofMinor($s->received_minor - $voucherReceived)->toDecimal(), // received when the sale was made
            'voucher_received' => Money::ofMinor($voucherReceived)->toDecimal(),               // received later by vouchers (not editable here)
            'customer_locked' => SaleEditRules::customerLocked($this->ctx, $s->id),
            'items' => $s->items->sortBy('id')->map(fn ($i) => [
                'imei' => $i->stockItem->imei, 'mobile' => $i->stockItem->deviceModel->brand->name . ' ' . $i->stockItem->deviceModel->name,
                'brand' => $i->stockItem->deviceModel->brand->name, 'model' => $i->stockItem->deviceModel->name,
                'variant' => $i->stockItem->variant?->name, 'color' => $i->stockItem->color?->name,
                'price' => Money::ofMinor($i->price_minor)->toDecimal(),
                'locked' => $returned->has($i->id), 'lock_reason' => $returned->has($i->id) ? 'Returned by customer' : null,
            ] + ($seesCost ? ['cost' => Money::ofMinor($i->cost_minor)->toDecimal()] : []))->values()->all(),
        ];
    }
}

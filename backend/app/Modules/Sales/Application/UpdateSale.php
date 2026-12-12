<?php
declare(strict_types=1);

namespace App\Modules\Sales\Application;

use App\Modules\Accounting\Application\LedgerWriter;
use App\Modules\Inventory\Infrastructure\Models\StockItem;
use App\Modules\Sales\Infrastructure\Models\{Sale, SaleItem};
use App\Shared\Application\DocumentEdits;
use App\Shared\Domain\{Imei, Money};
use App\Shared\Exceptions\AppException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Use case: edit a saved sale. Rules:
 *  - the form sends the whole invoice; phones are matched by IMEI;
 *  - a phone removed from the sale goes back to stock; a phone added is locked and sold exactly like in CreateSale;
 *  - lines the customer already returned are frozen (price and presence);
 *  - the cost of a line stays what it was when the sale was made, so past profit does not move;
 *  - the ledger is append-only: money changes are posted as differences (see LedgerWriter::restate);
 *  - receipts recorded later through vouchers are never touched: only "received at sale" is editable.
 */
final class UpdateSale
{
    public function __construct(
        private readonly TenantContext $ctx,
        private readonly LedgerWriter $ledger,
        private readonly DocumentEdits $edits,
    ) {}

    /** @param array{customer_id?:?int,sale_date:string,received?:?string,note?:?string,version:string,items:array<int,array>} $d */
    public function __invoke(int $id, array $d, int $userId): Sale
    {
        $branchId = $this->ctx->branchId();
        [$prices, $total] = $this->parse($d['items']);
        $customerId = ! empty($d['customer_id']) ? (int) $d['customer_id'] : null;
        $date = Carbon::parse($d['sale_date'])->toDateString();
        $newInitial = Money::parse($d['received'] ?? '0');

        return DB::transaction(function () use ($id, $d, $userId, $branchId, $prices, $total, $customerId, $date, $newInitial) {
            $sale = Sale::lockForUpdate()->findOrFail($id);
            SaleEditRules::assertEditableHere($sale, $branchId);
            ($d['version'] === (string) $sale->updated_at?->toIso8601String())
                || throw new AppException(409, 'STALE', 'This sale was changed by someone else. Reload it and try again.');

            $items = SaleItem::with('stockItem')->where('sale_id', $sale->id)->get()->keyBy(fn ($i) => $i->stockItem->imei);
            $returned = SaleEditRules::returnedItemIds($sale->id);
            $stockRows = StockItem::whereIn('id', $items->pluck('stock_item_id'))->lockForUpdate()->get()->keyBy('id');
            $voucherReceived = SaleEditRules::voucherReceived($this->ctx, $sale->id);

            $oldCustomer = $sale->customer_id ? (int) $sale->customer_id : null;
            ($customerId !== $oldCustomer && SaleEditRules::customerLocked($this->ctx, $sale->id))
                && throw new AppException(409, 'CUSTOMER_LOCKED', 'Receipts or returns were already recorded for this sale, so its customer cannot be changed.', ['customer_id' => ['Locked']]);

            // walk-in sales are always paid in full; a named customer's total received = at sale + later vouchers
            $newReceived = $customerId === null ? $total->minor : $newInitial->minor + $voucherReceived;
            $newReceived <= $total->minor || throw new AppException(422, 'OVERPAID',
                'Received amount is more than the sale total' . ($voucherReceived ? ' (receipts recorded later are included)' : '') . '.', ['received' => ['Cannot exceed the total']]);
            if ($customerId === null) {
                $newInitial = $total;
            }

            // ── what changes in the phone list ──
            $removed = $items->diffKeys($prices);
            $kept = $items->intersectByKeys($prices);
            $added = array_diff_key($prices, $items->all());
            $avail = $added
                ? StockItem::whereIn('imei', array_map('strval', array_keys($added)))->where('status', 'in_stock')->lockForUpdate()->get()->keyBy('imei')
                : collect();

            $problems = [];
            foreach ($removed as $imei => $it) {
                if ($returned->has($it->id)) { $problems[] = "{$imei}: was returned by the customer, so it cannot be removed"; }
                elseif ($stockRows->get($it->stock_item_id)?->status !== 'sold') { $problems[] = "{$imei}: is no longer marked as sold"; }
            }
            foreach ($kept as $imei => $it) {
                if ($returned->has($it->id) && $prices[$imei]->minor !== (int) $it->price_minor) {
                    $problems[] = "{$imei}: was returned by the customer, so its price cannot change";
                }
            }
            foreach ($added as $imei => $_) {
                $s = $avail->get($imei);
                if (! $s) { $problems[] = "{$imei}: not in stock (already sold or never purchased)"; }
                elseif ((int) $s->branch_id !== (int) $sale->branch_id) { $problems[] = "{$imei}: is in another branch"; }
            }
            $problems && throw new AppException(409, 'ITEMS_NOT_AVAILABLE', 'Some phones cannot be changed.', ['imei' => $problems]);

            $now = now();
            $changes = [];
            if ($removed->isNotEmpty()) {
                SaleItem::whereIn('id', $removed->pluck('id'))->delete();
                StockItem::whereIn('id', $removed->pluck('stock_item_id'))->update(['status' => 'in_stock', 'updated_at' => $now]);
                foreach ($removed as $imei => $_) { $changes[] = "Removed {$imei} (back in stock)"; }
            }
            foreach ($kept as $imei => $it) {
                if ($prices[$imei]->minor === (int) $it->price_minor) { continue; }
                $changes[] = "{$imei}: price " . Money::ofMinor((int) $it->price_minor)->toDecimal() . ' → ' . $prices[$imei]->toDecimal();
                SaleItem::whereKey($it->id)->update(['price_minor' => $prices[$imei]->minor, 'updated_at' => $now]);
            }
            if ($added) {
                DB::table('sale_items')->insert(collect($added)->map(fn (Money $price, $imei) => [
                    'tenant_id' => $this->ctx->tenantId(), 'sale_id' => $sale->id, 'stock_item_id' => $avail->get($imei)->id,
                    'price_minor' => $price->minor, 'cost_minor' => $avail->get($imei)->cost_minor, 'created_at' => $now, 'updated_at' => $now,
                ])->values()->all());
                StockItem::whereIn('id', $avail->pluck('id'))->update(['status' => 'sold', 'updated_at' => $now]);
                foreach ($added as $imei => $price) { $changes[] = "Added {$imei} at " . $price->toDecimal(); }
            }

            // ── header + money ──
            $names = DB::table('customers')->whereIn('id', array_filter([$oldCustomer, $customerId]))->pluck('name', 'id');
            $label = fn (?int $c) => $c === null ? 'Walk-in' : ($names[$c] ?? '?');
            $oldInitial = (int) $sale->received_minor - $voucherReceived;
            $oldDate = $sale->sale_date->toDateString();
            $customerId !== $oldCustomer && $changes[] = 'Customer: ' . $label($oldCustomer) . ' → ' . $label($customerId);
            $date !== $oldDate && $changes[] = "Date: {$oldDate} → {$date}";
            $total->minor !== (int) $sale->total_minor && $changes[] = 'Total: ' . Money::ofMinor($sale->total_minor)->toDecimal() . ' → ' . $total->toDecimal();
            $newInitial->minor !== $oldInitial && $changes[] = 'Received at sale: ' . Money::ofMinor($oldInitial)->toDecimal() . ' → ' . $newInitial->toDecimal();
            ($d['note'] ?? null) !== $sale->note && $changes[] = 'Note changed';

            if (! $changes) {
                return $sale; // nothing to save
            }

            $old = $oldCustomer ? ['party' => $oldCustomer, 'total' => Money::ofMinor((int) $sale->total_minor), 'paid' => Money::ofMinor($oldInitial), 'date' => $oldDate] : null;
            $new = $customerId ? ['party' => $customerId, 'total' => $total, 'paid' => $newInitial, 'date' => $date] : null; // walk-in: no ledger

            $sale->forceFill([
                'customer_id' => $customerId, 'sale_date' => $date, 'total_minor' => $total->minor,
                'received_minor' => $newReceived, 'note' => $d['note'] ?? null,
            ])->save();
            $sale->touch();

            $this->ledger->restate('customer', $old, $new, $sale->id, $sale->invoice_no, (int) $sale->branch_id, $userId);
            $this->edits->record('sale', $sale->id, $sale->invoice_no, (int) $sale->branch_id, $userId, $changes);

            return $sale;
        });
    }

    /** @return array{0: array<string,Money>, 1: Money} prices keyed by IMEI */
    private function parse(array $rows): array
    {
        $prices = [];
        $problems = [];
        $total = Money::ofMinor(0);
        foreach ($rows as $row) {
            try {
                $imei = (new Imei((string) $row['imei']))->value;
            } catch (InvalidArgumentException) {
                $problems[] = "{$row['imei']}: not a valid IMEI";
                continue;
            }
            if (isset($prices[$imei])) { $problems[] = "{$imei}: entered twice"; continue; }
            $prices[$imei] = Money::parse((string) $row['price']);
            $total = $total->add($prices[$imei]);
        }
        $problems && throw new AppException(422, 'INVALID_ITEMS', 'Please fix the IMEIs listed.', ['imei' => $problems]);
        return [$prices, $total];
    }
}

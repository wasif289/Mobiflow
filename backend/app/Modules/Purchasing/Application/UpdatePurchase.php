<?php
declare(strict_types=1);

namespace App\Modules\Purchasing\Application;

use App\Modules\Accounting\Application\LedgerWriter;
use App\Modules\Inventory\Infrastructure\Models\StockItem;
use App\Modules\Purchasing\Infrastructure\Models\Purchase;
use App\Shared\Application\DocumentEdits;
use App\Shared\Domain\{Imei, Money};
use App\Shared\Exceptions\AppException;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Use case: edit a saved purchase. Rules:
 *  - the form sends the whole bill; phones are matched by IMEI (a new IMEI = remove + add);
 *  - a locked phone (sold / returned / transferred ...) must stay exactly as it is;
 *  - the ledger is append-only, so money changes are posted as differences (see LedgerWriter::restate);
 *  - payments made later through vouchers are never touched: only "paid at purchase" is editable.
 */
final class UpdatePurchase
{
    public function __construct(
        private readonly TenantContext $ctx,
        private readonly LedgerWriter $ledger,
        private readonly DocumentEdits $edits,
    ) {}

    /** @param array{supplier_id:int,purchase_date:string,paid?:?string,note?:?string,version:string,items:array<int,array>} $d */
    public function __invoke(int $id, array $d, int $userId): Purchase
    {
        $branchId = $this->ctx->branchId();
        [$lines, $total] = $this->prepareItems($d['items']);
        $newInitial = Money::parse($d['paid'] ?? '0');
        $date = Carbon::parse($d['purchase_date'])->toDateString();

        return DB::transaction(function () use ($id, $d, $userId, $branchId, $lines, $total, $newInitial, $date) {
            $p = Purchase::lockForUpdate()->findOrFail($id);
            PurchaseEditRules::assertEditableHere($p, $branchId);
            ($d['version'] === (string) $p->updated_at?->toIso8601String())
                || throw new AppException(409, 'STALE', 'This purchase was changed by someone else. Reload it and try again.');

            $stock = StockItem::where('purchase_id', $p->id)->lockForUpdate()->get()->keyBy('imei');
            $locks = PurchaseEditRules::locks($p, $stock);
            $voucherPaid = PurchaseEditRules::voucherPaid($this->ctx, $p->id);

            $supplierChanged = (int) $d['supplier_id'] !== (int) $p->supplier_id;
            ($supplierChanged && PurchaseEditRules::supplierLocked($this->ctx, $p->id))
                && throw new AppException(409, 'SUPPLIER_LOCKED', 'Payments or returns were already recorded for this purchase, so its supplier cannot be changed.', ['supplier_id' => ['Locked']]);

            $newPaid = $newInitial->minor + $voucherPaid;
            $newPaid <= $total->minor || throw new AppException(422, 'OVERPAID',
                'Paid amount is more than the purchase total' . ($voucherPaid ? ' (payments made later are included)' : '') . '.', ['paid' => ['Cannot exceed the total']]);

            // ── what changes in the phone list ──
            $removed = $stock->diffKeys($lines);
            $kept = $stock->intersectByKeys($lines);
            $added = array_diff_key($lines, $stock->all());

            $problems = [];
            foreach ($removed as $imei => $s) {
                isset($locks[$s->id]) && $problems[] = "{$imei}: cannot be removed ({$locks[$s->id]})";
            }
            foreach ($kept as $imei => $s) {
                if (isset($locks[$s->id]) && ! $this->same($s, $lines[$imei])) {
                    $problems[] = "{$imei}: cannot be changed ({$locks[$s->id]})";
                }
            }
            $taken = $added ? StockItem::whereIn('imei', array_map('strval', array_keys($added)))->whereIn('status', StockItem::ACTIVE)->pluck('imei')->all() : [];
            foreach ($taken as $imei) {
                $problems[] = "{$imei}: is already in stock";
            }
            $problems && throw new AppException(409, 'ITEMS_LOCKED', 'Some phones cannot be changed.', ['imei' => $problems]);

            $now = now();
            $changes = [];
            if ($removed->isNotEmpty()) {
                StockItem::whereIn('id', $removed->pluck('id'))->delete();
                foreach ($removed as $imei => $s) { $changes[] = "Removed {$imei}"; }
            }
            foreach ($kept as $imei => $s) {
                if (isset($locks[$s->id]) || $this->same($s, $lines[$imei])) { continue; }
                $l = $lines[$imei];
                if ((int) $s->cost_minor !== $l['cost']->minor) {
                    $changes[] = "{$imei}: cost " . Money::ofMinor((int) $s->cost_minor)->toDecimal() . ' → ' . $l['cost']->toDecimal();
                }
                if ((int) $s->device_model_id !== (int) $l['device_model_id'] || (int) $s->variant_id !== (int) ($l['variant_id'] ?? 0) || (int) $s->color_id !== (int) ($l['color_id'] ?? 0)) {
                    $changes[] = "{$imei}: model / variant / colour changed";
                }
                StockItem::whereKey($s->id)->update([
                    'device_model_id' => $l['device_model_id'], 'variant_id' => $l['variant_id'] ?? null,
                    'color_id' => $l['color_id'] ?? null, 'cost_minor' => $l['cost']->minor, 'updated_at' => $now,
                ]);
            }
            if ($added) {
                StockItem::insert(array_map(fn (array $i) => [
                    'tenant_id' => $this->ctx->tenantId(), 'branch_id' => $p->branch_id, 'purchase_id' => $p->id,
                    'device_model_id' => $i['device_model_id'], 'variant_id' => $i['variant_id'] ?? null, 'color_id' => $i['color_id'] ?? null,
                    'imei' => $i['imei'], 'cost_minor' => $i['cost']->minor, 'status' => 'in_stock', 'created_at' => $now, 'updated_at' => $now,
                ], array_values($added)));
                foreach ($added as $imei => $i) { $changes[] = "Added {$imei} (cost " . $i['cost']->toDecimal() . ')'; }
            }

            // ── header + money ──
            $names = DB::table('suppliers')->whereIn('id', [(int) $p->supplier_id, (int) $d['supplier_id']])->pluck('name', 'id');
            $oldInitial = $p->paid_minor - $voucherPaid;
            $oldDate = $p->purchase_date->toDateString();
            $supplierChanged && $changes[] = 'Supplier: ' . ($names[(int) $p->supplier_id] ?? '?') . ' → ' . ($names[(int) $d['supplier_id']] ?? '?');
            $date !== $oldDate && $changes[] = "Date: {$oldDate} → {$date}";
            $total->minor !== (int) $p->total_minor && $changes[] = 'Total: ' . Money::ofMinor($p->total_minor)->toDecimal() . ' → ' . $total->toDecimal();
            $newInitial->minor !== $oldInitial && $changes[] = 'Paid at purchase: ' . Money::ofMinor($oldInitial)->toDecimal() . ' → ' . $newInitial->toDecimal();
            ($d['note'] ?? null) !== $p->note && $changes[] = 'Note changed';

            if (! $changes) {
                return $p; // nothing to save
            }

            $old = ['party' => (int) $p->supplier_id, 'total' => Money::ofMinor((int) $p->total_minor), 'paid' => Money::ofMinor($oldInitial), 'date' => $oldDate];
            $new = ['party' => (int) $d['supplier_id'], 'total' => $total, 'paid' => $newInitial, 'date' => $date];

            $p->forceFill([
                'supplier_id' => $d['supplier_id'], 'purchase_date' => $date, 'total_minor' => $total->minor,
                'paid_minor' => $newPaid, 'note' => $d['note'] ?? null,
            ])->save();
            $p->touch();

            $this->ledger->restate('supplier', $old, $new, $p->id, $p->invoice_no, (int) $p->branch_id, $userId);
            $this->edits->record('purchase', $p->id, $p->invoice_no, (int) $p->branch_id, $userId, $changes);

            return $p;
        });
    }

    private function same(StockItem $s, array $l): bool
    {
        return (int) $s->cost_minor === $l['cost']->minor && (int) $s->device_model_id === (int) $l['device_model_id']
            && (int) $s->variant_id === (int) ($l['variant_id'] ?? 0) && (int) $s->color_id === (int) ($l['color_id'] ?? 0);
    }

    /** @return array{0: array<string,array>, 1: Money} items keyed by IMEI */
    private function prepareItems(array $rows): array
    {
        $items = [];
        $problems = [];
        $total = Money::ofMinor(0);

        foreach ($rows as $row) {
            try {
                $imei = new Imei((string) $row['imei']);
            } catch (InvalidArgumentException) {
                $problems[] = "{$row['imei']}: not a valid IMEI";
                continue;
            }
            if (isset($items[$imei->value])) {
                $problems[] = "{$imei->value}: entered twice";
                continue;
            }
            $cost = Money::parse((string) $row['cost']);
            $items[$imei->value] = [...$row, 'imei' => $imei->value, 'cost' => $cost];
            $total = $total->add($cost);
        }

        if ($problems) {
            throw new AppException(422, 'INVALID_ITEMS', 'Please fix the IMEIs listed.', ['imei' => $problems]);
        }
        return [$items, $total];
    }
}

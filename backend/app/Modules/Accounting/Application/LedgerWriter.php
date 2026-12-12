<?php
declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Shared\Domain\Money;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The only place that writes ledger rows. Rules (ported from the old system):
 *  supplier balance = credit - debit  (positive: we owe them)
 *  customer balance = debit - credit  (positive: they owe us)
 * Walk-in sales never reach the ledger. Call inside the caller's transaction.
 */
final class LedgerWriter
{
    public function __construct(private readonly TenantContext $ctx) {}

    public function post(string $party, int $partyId, string $side, Money $amount, string $refType, int $refId,
                         string $description, string $date, int $branchId, int $userId): void
    {
        if ($amount->minor === 0) {
            return;
        }
        DB::table('ledger_entries')->insert([
            'tenant_id' => $this->ctx->tenantId(), 'branch_id' => $branchId, 'party_type' => $party, 'party_id' => $partyId,
            'entry_date' => $date, 'ref_type' => $refType, 'ref_id' => $refId, 'description' => $description,
            'debit_minor' => $side === 'debit' ? $amount->minor : 0, 'credit_minor' => $side === 'credit' ? $amount->minor : 0,
            'created_by' => $userId,
        ]);
    }

    public function purchase(int $supplierId, Money $total, Money $paid, int $id, string $invoice, string $date, int $branch, int $user): void
    {
        $this->post('supplier', $supplierId, 'credit', $total, 'purchase', $id, "Purchase {$invoice}", $date, $branch, $user);
        $this->post('supplier', $supplierId, 'debit', $paid, 'purchase_payment', $id, "Paid at purchase {$invoice}", $date, $branch, $user);
    }

    public function sale(int $customerId, Money $total, Money $received, int $id, string $invoice, string $date, int $branch, int $user): void
    {
        $this->post('customer', $customerId, 'debit', $total, 'sale', $id, "Sale {$invoice}", $date, $branch, $user);
        $this->post('customer', $customerId, 'credit', $received, 'sale_payment', $id, "Received at sale {$invoice}", $date, $branch, $user);
    }

    /**
     * Re-states a bill after it was edited. The ledger is append-only, so nothing is changed in place:
     *  - same party and same date: only the differences are posted;
     *  - otherwise the old postings are reversed (on the old date) and the new ones posted in full.
     * $old / $new are ['party' => int, 'total' => Money, 'paid' => Money, 'date' => 'Y-m-d'], or null when the bill has no ledger
     * side (a walk-in sale). "paid" is what was paid at the time of billing, not later vouchers (they carry their own entries).
     */
    public function restate(string $party, ?array $old, ?array $new, int $id, string $invoice, int $branch, int $user): void
    {
        $totalSide = $party === 'supplier' ? 'credit' : 'debit';
        $paidSide = $this->flip($totalSide);
        $ref = $party === 'supplier' ? 'purchase_edit' : 'sale_edit';

        if ($old && $new && $old['party'] === $new['party'] && $old['date'] === $new['date']) {
            $this->difference($party, $new['party'], $totalSide, $new['total']->minor - $old['total']->minor, $ref, $id, "{$invoice} edited (total)", $new['date'], $branch, $user);
            $this->difference($party, $new['party'], $paidSide, $new['paid']->minor - $old['paid']->minor, $ref, $id, "{$invoice} edited (payment)", $new['date'], $branch, $user);
            return;
        }
        if ($old) {
            $this->post($party, $old['party'], $this->flip($totalSide), $old['total'], $ref, $id, "Reversed {$invoice} (edited)", $old['date'], $branch, $user);
            $this->post($party, $old['party'], $this->flip($paidSide), $old['paid'], $ref, $id, "Reversed payment of {$invoice} (edited)", $old['date'], $branch, $user);
        }
        if ($new) {
            $this->post($party, $new['party'], $totalSide, $new['total'], $ref, $id, "{$invoice} (edited)", $new['date'], $branch, $user);
            $this->post($party, $new['party'], $paidSide, $new['paid'], $ref, $id, "Payment at {$invoice} (edited)", $new['date'], $branch, $user);
        }
    }

    private function difference(string $party, int $partyId, string $side, int $diff, string $ref, int $id, string $text, string $date, int $branch, int $user): void
    {
        if ($diff !== 0) {
            $this->post($party, $partyId, $diff > 0 ? $side : $this->flip($side), Money::ofMinor(abs($diff)), $ref, $id, $text, $date, $branch, $user);
        }
    }

    private function flip(string $side): string
    {
        return $side === 'credit' ? 'debit' : 'credit';
    }
}

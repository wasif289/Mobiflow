<?php
declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Infrastructure\GatewayRegistry;
use App\Modules\Platform\Application\{Notifier, Settings};
use App\Shared\Http\ListResponse as L;
use Illuminate\Support\Facades\DB;

/**
 * Settles one online payment: marks it paid and turns the plan on, or marks it
 * failed. Used by the webhook, by the "back from Safepay" check, by the
 * every-10-minutes reconcile and by the super admin's "Check now". Idempotent.
 */
final class ConfirmGatewayPayment
{
    /** An unfinished online payment is given up after this long. */
    public const GIVE_UP_HOURS = 48;

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly ActivateSubscription $activate,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param bool $trusted true when a signed webhook already said "paid"
     * @return string the payment's status afterwards: succeeded | pending | failed | ...
     */
    public function __invoke(int $paymentId, bool $trusted = false): string
    {
        $p = DB::table('payments')->where('id', $paymentId)->first();
        if (! $p || $p->status !== 'pending' || $p->method !== 'gateway') {
            return $p->status ?? 'missing';
        }

        $answer = $trusted ? true : $this->gateways->named($p->provider)?->confirm((string) $p->reference);

        if ($answer === null && $p->created_at < now()->subHours(self::GIVE_UP_HOURS)) {
            $answer = false;
        }
        if ($answer === null) {
            return 'pending';
        }

        $done = DB::transaction(function () use ($paymentId, $answer) {
            $row = DB::table('payments')->where('id', $paymentId)->lockForUpdate()->first();
            if ($row->status !== 'pending') {
                return null; // somebody else settled it a moment ago
            }
            DB::table('payments')->where('id', $paymentId)->update($answer
                ? ['status' => 'succeeded', 'reviewed_at' => now(), 'updated_at' => now()]
                : ['status' => 'failed', 'review_note' => 'The online payment was not completed.', 'reviewed_at' => now(), 'updated_at' => now()]);
            $answer && ($this->activate)((int) $row->invoice_id);

            return $row;
        });

        if ($done && $answer) {
            $this->receipt($done);
        }

        return $answer ? 'succeeded' : 'failed';
    }

    private function receipt(object $p): void
    {
        $inv = DB::table('subscription_invoices as i')->join('plans as pl', 'pl.id', '=', 'i.plan_id')->where('i.id', $p->invoice_id)
            ->first(['i.invoice_no', 'i.currency', 'i.period_months', 'pl.name as plan']);
        $ends = DB::table('tenants')->where('id', $p->tenant_id)->value('current_period_ends_at');

        $this->notifier->shopOwners((int) $p->tenant_id, 'payment received', [
            'Thank you! We received your payment of ' . $inv->currency . ' ' . number_format((float) L::m($p->amount_minor), 2) . " for invoice {$inv->invoice_no}.",
            "Your {$inv->plan} plan is active" . ($ends ? ' until ' . \Illuminate\Support\Carbon::parse($ends)->format('d M Y') : '') . '.',
            'Questions? ' . (Settings::get('support_email') ?: Settings::get('support_phone') ?: 'Reply to this email.'),
        ]);
    }
}

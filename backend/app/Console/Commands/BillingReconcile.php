<?php
declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Billing\Application\ConfirmGatewayPayment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Every 10 minutes: asks the gateway about online payments still open, in case a
 * webhook never arrived (server down, wrong URL). Gives up on them after 48 hours.
 */
final class BillingReconcile extends Command
{
    protected $signature = 'billing:reconcile';
    protected $description = 'Settle online payments whose webhook did not arrive';

    public function handle(ConfirmGatewayPayment $confirm): int
    {
        $ids = DB::table('payments')->where('method', 'gateway')->where('status', 'pending')
            ->where('created_at', '<', now()->subMinutes(3))->orderBy('id')->limit(200)->pluck('id');

        $counts = [];
        foreach ($ids as $id) {
            $s = $confirm((int) $id);
            $counts[$s] = ($counts[$s] ?? 0) + 1;
        }

        $this->info($counts ? json_encode($counts) : 'nothing open');
        return self::SUCCESS;
    }
}

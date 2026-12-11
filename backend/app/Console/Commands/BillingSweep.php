<?php
declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Platform\Application\{Notifier, Settings};
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daily lifecycle: trial/active -> past_due (grace, still works) -> suspended (read-only).
 * Also emails the owners a few days before the trial or the paid period ends.
 * Scheduled in routes/console.php.
 */
final class BillingSweep extends Command
{
    protected $signature = 'billing:sweep';
    protected $description = 'Move shops through trial, past due and suspended based on their dates, and send renewal reminders';

    public function handle(Notifier $notifier): int
    {
        $now = now();
        $grace = $now->copy()->subDays((int) Settings::get('grace_days'));
        $t = fn () => DB::table('tenants')->whereNull('deleted_at');

        $a = $t()->where('status', 'trial')->where('trial_ends_at', '<', $now)->update(['status' => 'past_due', 'updated_at' => $now]);
        $b = $t()->where('status', 'active')->where('current_period_ends_at', '<', $now)->update(['status' => 'past_due', 'updated_at' => $now]);
        $c = $t()->where('status', 'past_due')->whereRaw('coalesce(current_period_ends_at, trial_ends_at) < ?', [$grace])->update(['status' => 'suspended', 'updated_at' => $now]);

        $reminded = $this->reminders($notifier);

        $this->info('past_due: ' . ($a + $b) . ", suspended: {$c}, reminders: {$reminded}");
        return self::SUCCESS;
    }

    /** "Your plan ends in 3 days": once per shop per reminder day. */
    private function reminders(Notifier $notifier): int
    {
        $days = array_map('intval', (array) Settings::get('reminder_days'));
        $sent = 0;

        foreach ($days as $d) {
            $day = now()->addDays($d);
            $shops = DB::table('tenants')->whereNull('deleted_at')->whereIn('status', ['trial', 'active'])
                ->whereRaw("(case when status = 'trial' then trial_ends_at else current_period_ends_at end)::date = ?", [$day->toDateString()])
                ->get(['id', 'name', 'status', 'settings', 'trial_ends_at', 'current_period_ends_at']);

            foreach ($shops as $s) {
                $settings = json_decode((string) $s->settings, true) ?: [];
                $key = $day->toDateString() . "|{$d}";
                if (($settings['last_reminder'] ?? null) === $key) {
                    continue;
                }

                $ends = Carbon::parse($s->status === 'trial' ? $s->trial_ends_at : $s->current_period_ends_at)->format('d M Y');
                $what = $s->status === 'trial' ? 'free trial' : 'subscription';
                $notifier->shopOwners((int) $s->id, "your {$what} ends in {$d} day" . ($d === 1 ? '' : 's'), [
                    "Your {$what} for {$s->name} ends on {$ends}.",
                    'To keep using it without a break, open Billing in the app and pay online with Safepay (card, bank account or wallet).',
                ]);
                DB::table('tenants')->where('id', $s->id)->update(['settings' => json_encode(['last_reminder' => $key] + $settings)]);
                $sent++;
            }
        }

        return $sent;
    }
}

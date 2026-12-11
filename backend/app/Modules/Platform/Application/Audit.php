<?php
declare(strict_types=1);

namespace App\Modules\Platform\Application;

use App\Modules\Platform\Infrastructure\SuperAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Every change a super admin makes is written down: who, what, to which shop, from where. */
final class Audit
{
    public static function log(Request $r, string $action, string $summary, ?string $targetType = null, ?int $targetId = null, array $details = []): void
    {
        $admin = $r->user();

        DB::table('platform_audit_logs')->insert([
            'super_admin_id' => $admin instanceof SuperAdmin ? $admin->id : null,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'summary' => mb_substr($summary, 0, 300),
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            'ip' => $r->ip(),
            'created_at' => now(),
        ]);
    }
}

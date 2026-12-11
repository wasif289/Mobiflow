<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Modules\Platform\Infrastructure\SuperAdmin;
use App\Shared\Exceptions\AppException;
use Closure;
use Illuminate\Http\Request;

final class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $a = $request->user();
        $a instanceof SuperAdmin || throw new AppException(403, 'FORBIDDEN', 'Platform administrators only.');
        $a->is_active || throw new AppException(403, 'ADMIN_DISABLED', 'This admin account is switched off.');
        return $next($request);
    }
}

<?php
declare(strict_types=1);

namespace App\Shared\Tenancy;

use App\Modules\Platform\Application\Settings;
use App\Shared\Exceptions\AppException;
use Closure;
use Illuminate\Http\Request;

/** A part of the product the super admin switched off answers 403 for every shop. */
final class ModuleSwitch
{
    public function handle(Request $request, Closure $next)
    {
        if ($module = Settings::blockedModule($request->path())) {
            throw new AppException(403, 'MODULE_OFF', 'This part (' . Settings::MODULES[$module] . ') is switched off.');
        }

        return $next($request);
    }
}

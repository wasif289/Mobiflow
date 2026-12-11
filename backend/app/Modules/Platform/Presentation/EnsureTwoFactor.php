<?php
declare(strict_types=1);

namespace App\Modules\Platform\Presentation;

use App\Shared\Exceptions\AppException;
use Closure;
use Illuminate\Http\Request;

/** Real work in the panel needs two-step sign-in switched on first (when required). */
final class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        if (config('platform.require_2fa') && ! $request->user()->hasTwoFactor()) {
            throw new AppException(403, 'TWO_FACTOR_REQUIRED', 'Turn on two-step sign-in first (Security).');
        }
        return $next($request);
    }
}

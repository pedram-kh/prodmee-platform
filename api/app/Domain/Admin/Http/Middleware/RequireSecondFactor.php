<?php

namespace App\Domain\Admin\Http\Middleware;

use App\Domain\Identity\Services\SecondFactor\SecondFactorRequired;
use App\Domain\Identity\Services\SecondFactor\SecondFactorStale;
use App\Domain\Identity\Services\SecondFactors;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin area needs a second factor passed on this sign-in token (P1-07, D5; P1 = A):
 * - `second.factor`: within 12 hours (P2), otherwise 403 second_factor_required;
 * - `second.factor:fresh`: within 15 minutes, for sensitive actions (P3), otherwise
 *   403 second_factor_stale (the web asks for a code and retries).
 */
final class RequireSecondFactor
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $freshness = 'session'): Response
    {
        if (! SecondFactors::requestPassedWithin($request, SecondFactors::LIFETIME_HOURS * 60)) {
            throw new SecondFactorRequired;
        }
        if ($freshness === 'fresh' && ! SecondFactors::requestPassedWithin($request, SecondFactors::STEP_UP_MINUTES)) {
            throw new SecondFactorStale;
        }

        return $next($request);
    }
}

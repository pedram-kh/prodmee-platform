<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * TD-004 (Staging S-01): /api/v1/health, `prodmee.http.health_per_minute` per client address (the
 * address TrustLoadBalancer believes, TD-010).
 *
 * The limit lives in the cache (Redis). When the cache is unreachable the limit is skipped, never
 * the report: /health must still answer 503 and name the failing check during an outage (the image
 * smoke test, step 4). A plain `throttle:` middleware would answer 500 there.
 */
final class ThrottleHealth
{
    public function __construct(private readonly RateLimiter $limiter) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'health:ip:'.$request->ip();
        $max = config()->integer('prodmee.http.health_per_minute');
        $tooMany = false;
        try {
            $tooMany = $this->limiter->tooManyAttempts($key, $max);
            if (! $tooMany) {
                $this->limiter->hit($key, 60);
            }
        } catch (\Throwable $e) {
            Log::warning('health.limit_unavailable', ['exception' => $e::class]);
        }
        if ($tooMany) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 60]);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * TD-010 (Staging S-01): believe forwarded headers only from the load balancer's ranges
 * (`prodmee.http.trusted_proxies`), and only X-Forwarded-For.
 *
 * X-Forwarded-Proto, -Host and -Port are not trusted: the load balancer is reached over HTTP inside
 * the VPC (CloudFront terminates HTTPS), so its Proto would say http, and the application builds no
 * links from the request (APP_URL and WEB_URL are configured).
 */
final class TrustLoadBalancer extends TrustProxies
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR;

    /**
     * The configured ranges; `TrustProxies::at()` (tests) still wins, as in Laravel's middleware.
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        if (self::$alwaysTrustProxies) {
            return self::$alwaysTrustProxies;
        }
        $ranges = config('prodmee.http.trusted_proxies');

        return is_array($ranges) && $ranges !== [] ? array_values(array_filter($ranges, 'is_string')) : null;
    }

    protected function headers()
    {
        return self::$alwaysTrustHeaders ?: Request::HEADER_X_FORWARDED_FOR;
    }
}

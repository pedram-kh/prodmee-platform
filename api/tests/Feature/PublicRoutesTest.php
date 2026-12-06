<?php

namespace Tests\Feature;

use Tests\TestCase;

/*
| Every route requires authentication (auth:sanctum) except an explicit public allowlist
| (P1-01, D10). Replaces P0's RoutesTest. The application is booted with APP_DEBUG=true, because
| packages tend to add development routes only when debug is on (P0-02 BR6).
*/
final class PublicRoutesTest extends TestCase
{
    /** Method and URI of every route that may be called without a token. */
    public const PUBLIC_ROUTES = [
        'GET api/v1/health',
        'GET api/v1/live',
        'POST api/v1/auth/login-code',
        'POST api/v1/auth/login',
        'GET api/v1/auth/options',
        // P4 (Clearance Q3): writer sign-up, behind `signup.open`.
        'POST api/v1/auth/signup',
        'POST api/v1/auth/signup/verify',
        // P2-04 (DA-T5): a client's share page, a showcase, a showcase's project, and a document of either.
        'GET api/v1/public/share/{token}',
        'GET api/v1/public/showcase/{token}',
        'GET api/v1/public/showcase/{token}/projects/{projectId}',
        // CH-010 T6: a person's calendar subscribe link (tenancy.md X12, setter S9).
        'GET api/v1/public/calendar/{token}.ics',
        'POST api/v1/public/{kind}/{token}/documents/{document}/url',
    ];

    public function test_every_route_requires_authentication_except_the_public_allowlist(): void
    {
        $previous = getenv('APP_DEBUG');
        $this->setAppDebug('true');

        try {
            $this->refreshApplication();
            $this->assertTrue(config('app.debug'));

            $seenPublic = [];
            $unprotected = [];

            foreach (app('router')->getRoutes()->getRoutes() as $route) {
                $this->assertStringStartsWith('api/v1/', $route->uri(), 'Only /api/v1 routes may exist.');

                $method = collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->first();
                $key = $method.' '.$route->uri();
                $authenticated = in_array('auth:sanctum', $route->gatherMiddleware(), true);

                if (in_array($key, self::PUBLIC_ROUTES, true)) {
                    $seenPublic[] = $key;
                    $this->assertFalse($authenticated, "$key is in the public allowlist but requires a token.");
                } elseif (! $authenticated) {
                    $unprotected[] = $key;
                }
            }

            $this->assertSame([], $unprotected, 'Routes without auth:sanctum that are not in the allowlist.');
            sort($seenPublic);
            $expected = self::PUBLIC_ROUTES;
            sort($expected);
            $this->assertSame($expected, $seenPublic, 'Every allowlisted route must exist (no stale entries).');
        } finally {
            $this->setAppDebug($previous === false ? 'false' : $previous);
            $this->refreshApplication();
        }
    }

    private function setAppDebug(string $value): void
    {
        putenv('APP_DEBUG='.$value);
        $_ENV['APP_DEBUG'] = $value;
        $_SERVER['APP_DEBUG'] = $value;
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Tests\TestCase;

/*
| P0-01 shipped exactly one route; P0-03 adds the liveness route (S3), nothing else. Scramble's /docs/api, /docs/api.json
| and dev-tools routes are not registered (P0-02, P5 = A). The application is booted again with
| APP_DEBUG=true, because packages tend to add development routes only when debug is on.
|
| A class-based test (Pest runs these too) so `refreshApplication()` is typed for Larastan.
*/
final class RoutesTest extends TestCase
{
    public function test_only_the_health_and_live_routes_are_registered(): void
    {
        $previous = getenv('APP_DEBUG');
        $this->setAppDebug('true');

        try {
            $this->refreshApplication();
            $this->assertTrue(config('app.debug'));

            $uris = collect(app('router')->getRoutes()->getRoutes())
                ->map(fn (Route $route): string => $route->uri())
                ->values()
                ->all();

            $this->assertSame(['api/v1/health', 'api/v1/live'], $uris);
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

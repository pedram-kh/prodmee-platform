<?php

namespace App\Providers;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Horizon (P1-05, D8). The dashboard is not exposed anywhere (P10 = A): it authenticates with a
 * browser session and this API is bearer-only, so there is nothing to protect it with. Its routes
 * are removed once the application has booted, so /horizon does not exist (and only /api/v1 routes
 * do: PublicRoutesTest); the gate refuses everyone as well, should a route ever come back. Queues
 * are inspected with horizon:status, queue:failed and the logs.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $this->app->booted(function (): void {
            $router = $this->app->make(Router::class);
            $kept = new RouteCollection;
            foreach ($router->getRoutes()->getRoutes() as $route) {
                if (! self::isHorizon($route)) {
                    $kept->add($route);
                }
            }
            $router->setRoutes($kept);
        });
    }

    protected function authorization(): void
    {
        Horizon::auth(fn (): bool => false);
    }

    private static function isHorizon(Route $route): bool
    {
        $path = config('horizon.path');

        return str_starts_with($route->uri(), (is_string($path) ? $path : 'horizon'));
    }
}

<?php

use App\Domain\Content\Http\Middleware\EnsureContentEnabled;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/*
| CH-012 (H2): every route of the content marketplace sits behind the one gate, `content:writers` (the
| writer's side) or `content:company` (the company's Content). A content route is one whose name or
| address is the marketplace's. Listed exceptions only: the platform's formats and genres, and the
| platform admin's moderation (H2e).
*/

/** @return list<Route> */
function marketplaceRoutes(): array
{
    $out = [];
    foreach (Router::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $uri = $route->uri();
        if (str_starts_with($uri, 'api/v1/admin/')) {
            continue; // H2e: Admin → Stories and Content lists stay.
        }
        if ($uri === 'api/v1/content-lists') {
            continue; // Plan P2: the platform's formats and genres, no story, offer or person.
        }
        $content = preg_match('#^api/v1/(content/|me/(content|stories|offers|requests|writer)(/|$)|auth/signup)#', $uri) === 1
            || preg_match('/^v1\.(content\.|me\.(content|stories|offers|requests|writer)\.|auth\.signup)/', $name) === 1;
        if ($content) {
            $out[] = $route;
        }
    }

    return $out;
}

function gateOf(Route $route): ?string
{
    foreach ($route->gatherMiddleware() as $middleware) {
        if (is_string($middleware) && preg_match('/^content:(writers|company)$/', $middleware, $m) === 1) {
            return $m[1];
        }
        if ($middleware === EnsureContentEnabled::class) {
            return 'writers';
        }
    }

    return null;
}

it('puts every content route behind the content gate (CH-012 H2)', function () {
    $routes = marketplaceRoutes();
    expect(count($routes))->toBeGreaterThan(40);

    $ungated = [];
    foreach ($routes as $route) {
        if (gateOf($route) === null) {
            $ungated[] = implode('|', $route->methods()).' '.$route->uri();
        }
    }
    expect($ungated)->toBe([]);
});

it('gates the company\'s Content by the company and the writer\'s side by the global value', function () {
    foreach (marketplaceRoutes() as $route) {
        $expected = str_starts_with($route->uri(), 'api/v1/content/') ? 'company' : 'writers';
        expect(gateOf($route))->toBe($expected, $route->uri());
    }
});

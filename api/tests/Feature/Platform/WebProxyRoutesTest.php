<?php

use Illuminate\Support\Facades\Route;

/*
| PROD-COMPOSE-01: the web container (web/docker/nginx.conf) sends to the API exactly the paths staging's
| CloudFront sends (infra/terraform/staging/edge.tf, its path_pattern behaviours). Every route the API
| serves must sit under one of them, or no browser could reach it through either front.
*/

/** @return list<string> URI prefixes, without the leading slash (e.g. "api/") */
function cloudFrontApiPrefixes(): array
{
    $edge = (string) file_get_contents(base_path('../infra/terraform/staging/edge.tf'));
    preg_match_all('/path_pattern\s*=\s*"([^"]+)"/', $edge, $m);

    return array_map(fn (string $p): string => ltrim(rtrim($p, '*'), '/'), $m[1]);
}

test('every API route is under a path CloudFront and the web container send to the API', function () {
    $prefixes = cloudFrontApiPrefixes();
    expect($prefixes)->not->toBeEmpty();

    $unreachable = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        $covered = array_filter($prefixes, fn (string $p): bool => str_starts_with($uri.'/', $p));
        if ($covered === []) {
            $unreachable[] = implode('|', $route->methods()).' '.$uri;
        }
    }

    expect($unreachable)->toBe([]);
});

test('the web container proxies the same prefixes as CloudFront, and nothing else', function () {
    $nginx = (string) file_get_contents(base_path('../web/docker/nginx.conf'));
    preg_match_all('/location \^~ \/([^ ]+) \{\s*\n\s*include[^\n]*\n(?:[^}]*\n)*?\s*proxy_pass /', $nginx, $m);

    $proxied = $m[1];
    sort($proxied);
    $cloudFront = cloudFrontApiPrefixes();
    sort($cloudFront);

    expect($proxied)->toBe($cloudFront)
        ->and(substr_count($nginx, 'proxy_pass '))->toBe(count($cloudFront));
});

test('the calendar feed and the public pages\' data are among the routes so covered', function () {
    $uris = array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes());

    expect($uris)->toContain('api/v1/public/calendar/{token}.ics')
        ->and(array_filter($uris, fn (string $u): bool => str_contains($u, 'public')))->not->toBeEmpty();
});

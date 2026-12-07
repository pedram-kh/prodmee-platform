<?php

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\json;

/*
| P1-07 D2, D5, D9: every route under /api/v1/admin, found from the router (so a new admin route is
| covered without being listed here):
| - a company owner, a company admin, a member, an external and a person with no company: 404 (the
|   area does not exist for them);
| - a platform admin whose device has not passed the second factor: 403 second_factor_required,
|   except the four second-factor routes;
| - a platform admin whose pass is older than 15 minutes, on a sensitive route: 403
|   second_factor_stale;
| - a disabled platform admin: 401; a demoted one, with a token that had passed: 404.
| "Eligible in every way but one" for each.
*/

const SECOND_FACTOR_ROUTES = ['v1.admin.second_factor.show', 'v1.admin.second_factor.enrol', 'v1.admin.second_factor.confirm', 'v1.admin.second_factor.verify'];

/** @return list<array{0: string, 1: string, 2: string, 3: bool}> name, method, uri, fresh */
function adminRoutes(): array
{
    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/admin')) {
            continue;
        }
        // P4 run 3: the content lists' routes take a kind and a code, not an id.
        $named = str_replace(['{flag}', '{kind}', '{code}'], ['mail.outbound', 'format', 'series'], $route->uri());
        $uri = '/'.(string) preg_replace('/\{[^}]+\}/', '0192f0c8-0000-7000-8000-000000000001', $named);
        $fresh = in_array('second.factor:fresh', $route->gatherMiddleware(), true);
        $routes[] = [(string) $route->getName(), $route->methods()[0], $uri, $fresh];
    }

    return $routes;
}

test('the admin area has routes, and every one is behind the platform-admin gate', function () {
    expect(count(adminRoutes()))->toBeGreaterThanOrEqual(5);
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/v1/admin')) {
            expect($route->gatherMiddleware())->toContain('auth:sanctum')->toContain('platform.admin');
            if (! in_array($route->getName(), SECOND_FACTOR_ROUTES, true)) {
                expect($route->gatherMiddleware())->toContain('second.factor');
            }
        }
    }
});

test('the admin area does not exist for anyone but a platform admin (404)', function (string $who) {
    $company = makeCompany();
    $user = match ($who) {
        'no company' => User::factory()->create(),
        default => memberOf($company, $who),
    };
    foreach (adminRoutes() as [$name, $method, $uri]) {
        $headers = signedInHeaders($user) + ['X-Company' => $company->id];
        $response = json($method, '/'.ltrim($uri, '/'), [], $headers);
        expect($response->status())->toBe(404, "{$who} on {$name}");
    }
})->with(['owner', 'admin', 'member', 'external', 'no company']);

test('a platform admin whose device has not passed the second factor reaches only the second-factor routes', function () {
    [$admin] = enrolledAdmin();
    foreach (adminRoutes() as [$name, $method, $uri]) {
        [$headers] = adminHeaders($admin, null);
        $response = json($method, $uri, [], $headers);
        if (in_array($name, SECOND_FACTOR_ROUTES, true)) {
            expect(in_array($response->status(), [403, 404], true))->toBeFalse($name);
        } else {
            expect($response->status())->toBe(403, $name)
                ->and($response->json('error.code'))->toBe('second_factor_required', $name);
        }
    }
});

test('a sensitive action needs a pass from the last 15 minutes (step-up)', function () {
    [$admin] = enrolledAdmin();
    $fresh = array_filter(adminRoutes(), fn (array $r) => $r[3]);
    foreach ($fresh as [$name, $method, $uri]) {
        [$headers] = adminHeaders($admin, 16);
        expect(json($method, $uri, [], $headers)->json('error.code'))->toBe('second_factor_stale', $name);
    }
})->skip(fn (): bool => array_filter(adminRoutes(), fn (array $r) => $r[3]) === [], 'No sensitive admin route yet (S2 adds them).');

test('a disabled platform admin is refused (401); a demoted one is refused (404) whatever their token passed', function () {
    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin);
    json('GET', '/api/v1/admin/activity', [], $headers)->assertOk();

    $admin->forceFill(['platform_role' => PlatformRole::None])->save();
    app('auth')->forgetGuards();
    json('GET', '/api/v1/admin/activity', [], $headers)->assertNotFound();

    $admin->forceFill(['platform_role' => PlatformRole::Admin, 'status' => UserStatus::Disabled])->save();
    app('auth')->forgetGuards();
    json('GET', '/api/v1/admin/activity', [], $headers)->assertUnauthorized();
});

<?php

use App\Domain\Admin\Http\Middleware\RequirePlatformAdmin;
use App\Domain\Admin\Http\Middleware\RequireSecondFactor;
use App\Domain\Content\Http\Middleware\EnsureContentEnabled;
use App\Domain\Content\Http\Middleware\EnsureWriter;
use App\Domain\Tenancy\Http\Middleware\SetCurrentCompany;
use App\Http\Middleware\SetLocaleFromRequest;
use App\Http\Middleware\TrustLoadBalancer;
use App\Support\Api\ErrorRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // TD-010 (Staging S-01): forwarded headers only from the load balancer's ranges.
        $middleware->replace(TrustProxies::class, TrustLoadBalancer::class);
        $middleware->api(prepend: [SetLocaleFromRequest::class]);
        // Bearer-token API: never redirect a guest to a login page; the error envelope answers 401.
        $middleware->redirectGuestsTo(fn () => null);
        // The current company (P1-02, D3). It must run before route-model binding, which would
        // otherwise query a company-owned model with no current company (inventory I2, P-6).
        // One call: alias() replaces the list, it does not add to it. The platform admin console
        // (P1-07, D2, D5) is invisible to others and behind a second factor.
        $middleware->alias([
            'company' => SetCurrentCompany::class,
            'platform.admin' => RequirePlatformAdmin::class,
            'second.factor' => RequireSecondFactor::class,
            // P4: the writer's routes (the writer persona; no company).
            'writer' => EnsureWriter::class,
            // CH-012: the content marketplace's routes, 404 while `content.enabled` is off.
            'content' => EnsureContentEnabled::class,
        ]);
        $middleware->prependToPriorityList(SubstituteBindings::class, SetCurrentCompany::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Every api/* error in the envelope from 04-API-DESIGN.md (P1-01, P4 = A).
        $exceptions->render(fn (Throwable $e, Request $request) => ErrorRenderer::render($e, $request));
    })->create();

// Runners that must not depend on a developer's api/.env (the end-to-end servers and seed,
// `composer openapi`) set PRODMEE_ENVIRONMENT_FILE to an empty environment file, the same
// mechanism as the Pest suite (tests/TestCase.php). Every value then comes from the process
// environment, as in CI and in the image. Unset everywhere else (P1-03 e2e environment fix).
$environmentFile = getenv('PRODMEE_ENVIRONMENT_FILE');
if (is_string($environmentFile) && $environmentFile !== '') {
    $path = str_starts_with($environmentFile, '/') ? $environmentFile : $app->basePath($environmentFile);
    $app->useEnvironmentPath(dirname($path));
    $app->loadEnvironmentFrom(basename($path));
}

return $app;

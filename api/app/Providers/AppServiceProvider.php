<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scramble is a dev dependency: it generates the committed OpenAPI spec and is not
        // installed in production builds (P0-02, D4).
        if (class_exists(Scramble::class)) {
            // No /docs/api UI or JSON routes; the spec is the committed file (P0-02, P5 = A).
            Scramble::ignoreDefaultRoutes();
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (class_exists(Scramble::class)) {
            // A relative server URL, so the spec does not depend on APP_URL and is identical
            // locally and in CI (the contract check compares it byte for byte).
            Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->servers = [new Server('/api/v1')];
                // The active company for routes behind the `company` middleware (P1-02).
                $company = SecurityScheme::apiKey('header', 'X-Company');
                assert($company instanceof SecurityScheme);
                $company->setDescription('The active company id (UUID). Required on /company routes; sent by web/src/api/http.ts.');
                $openApi->components->addSecurityScheme('company', $company);
            });
        }
    }
}

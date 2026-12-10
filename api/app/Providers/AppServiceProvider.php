<?php

namespace App\Providers;

use App\Console\Legacy\LegacyBuckets;
use App\Support\Database\TestDatabases;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // F1 (P1-06 review): the testing environment boots only against a test database. Here,
        // during registration, no query has run yet (no provider queries while registering).
        TestDatabases::assertTestingDatabase($this->app->environment(), $this->config());

        // LEGACY-02: one S3 client per outside bucket for the life of the process.
        $this->app->singleton(LegacyBuckets::class);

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
        // F1 (P1-06 review): migrate:fresh, migrate:refresh, migrate:reset and db:wipe only against
        // a test database, in every environment (TestDatabases explains the two layers).
        TestDatabases::prohibitDestructiveCommands($this->config());
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => TestDatabases::guardCommand($event, $this->config()));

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

    private function config(): Repository
    {
        return $this->app->make(Repository::class);
    }
}

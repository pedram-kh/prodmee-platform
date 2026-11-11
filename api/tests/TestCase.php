<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests never read api/.env (D8). Every value comes from phpunit.xml, so Laravel
     * is pointed at an empty fixture instead of probing for a .env file.
     */
    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require Application::inferBasePath().'/bootstrap/app.php';

        $app->useEnvironmentPath(__DIR__);
        $app->loadEnvironmentFrom('environment.empty');

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}

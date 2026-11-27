<?php

namespace App\Domain\Greenlight;

use Illuminate\Support\ServiceProvider;

/**
 * The greenlight committee (phase 3, P3-plan.md): a project's pipeline from intake to the committee's
 * vote, inside the project's own company. Partners, externals and clients never reach it (P4 = A).
 */
class GreenlightServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}

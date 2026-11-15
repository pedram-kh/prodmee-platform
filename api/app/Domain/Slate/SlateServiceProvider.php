<?php

namespace App\Domain\Slate;

use Illuminate\Support\ServiceProvider;

/**
 * The Slate door (phase 2; P2-01): projects, the stage board, checklist, comments, links, and a
 * company's own formats and genres. Policies and Sícala tools are registered here.
 */
class SlateServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}

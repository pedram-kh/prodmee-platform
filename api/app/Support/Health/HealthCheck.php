<?php

namespace App\Support\Health;

/**
 * One dependency the API needs in order to work (P0-01, D5).
 *
 * A check never throws and never exposes why it failed: the reason is logged
 * server-side, and callers only learn ok or failing.
 */
interface HealthCheck
{
    /** Stable key used in the health response, for example "database". */
    public function name(): string;

    /** True when the dependency answered correctly. */
    public function passes(): bool;
}

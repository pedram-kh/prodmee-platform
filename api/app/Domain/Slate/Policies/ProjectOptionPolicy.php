<?php

namespace App\Domain\Slate\Policies;

use App\Domain\Slate\Services\ProjectAccess;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A company's own formats and genres (P2-01, C7): every member who sees projects reads them (the
 * dropdowns); owners and admins manage them in Settings.
 */
final class ProjectOptionPolicy
{
    public function __construct(private readonly ProjectAccess $access) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->access->seesProjects();
    }

    public function manage(Authenticatable $user): bool
    {
        return $this->access->manages();
    }
}

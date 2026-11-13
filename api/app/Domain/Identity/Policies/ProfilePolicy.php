<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Enums\ProfileVisibility;
use App\Domain\Identity\Models\Profile;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who sees a profile through GET /profiles/{user} (P1-04, P7 = A): its owner, or anyone signed in
 * when it is public. Private and connections answer 404 to others. Colleagues see private profiles
 * only through the company route, under the member-list rule (Tenancy, C1).
 */
final class ProfilePolicy
{
    public function view(Authenticatable $viewer, Profile $profile): bool
    {
        return $viewer->getAuthIdentifier() === $profile->user_id
            || $profile->visibility === ProfileVisibility::Public;
    }
}

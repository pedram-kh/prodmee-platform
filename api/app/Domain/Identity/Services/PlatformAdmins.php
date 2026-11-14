<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;

/** Who is a platform admin (P1-07, D2): `users.platform_role = admin` on an active account, read on every request. */
final class PlatformAdmins
{
    public static function is(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $user->platform_role === PlatformRole::Admin && $user->status === UserStatus::Active;
    }

    /** The count of active platform admins (the last one cannot be disabled, P10). */
    public static function activeCount(): int
    {
        return User::query()->where('platform_role', PlatformRole::Admin->value)->where('status', UserStatus::Active->value)->count();
    }
}

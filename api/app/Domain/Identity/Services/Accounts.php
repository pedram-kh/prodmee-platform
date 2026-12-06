<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Identity domain's service for other domains (P1-02, P1 = A): find accounts, create an
 * invited account, and read names and emails by id. Other domains never touch `users` directly.
 */
final class Accounts
{
    public function find(string $email): ?AccountRef
    {
        $user = self::withShownName()->where('users.email', User::normaliseEmail($email))->first();

        return $user === null ? null : self::ref($user);
    }

    public function findById(string $id): ?AccountRef
    {
        $user = self::withShownName()->where('users.id', $id)->first();

        return $user instanceof User ? self::ref($user) : null;
    }

    /**
     * The account for this email, created as `invited` when none exists (D5). The name and locale
     * are used only for a new account; an existing account is returned unchanged.
     *
     * @return array{0: AccountRef, 1: bool} the account, and whether it was created now
     */
    public function findOrInvite(string $email, string $name, string $locale): array
    {
        $email = User::normaliseEmail($email);
        $locale = in_array($locale, Locale::active(), true) ? $locale : Locale::En->value;

        // createOrFirst: safe when two invitations for the same new email race (unique email).
        $user = User::query()->createOrFirst(
            ['email' => $email],
            ['name' => $name, 'locale' => $locale, 'status' => UserStatus::Invited],
        );

        $created = $user->wasRecentlyCreated;
        $shown = self::withShownName()->where('users.id', $user->id)->first();

        return [self::ref($shown instanceof User ? $shown : $user), $created];
    }

    /**
     * P4 (Clearance Q5): the ids of accounts that are not disabled, as a subquery, so Content's
     * Discover can leave a blocked writer's stories out without reading `users` itself.
     *
     * @return Builder<User>
     */
    public function enabledIds(): Builder
    {
        return User::query()->select('id')->where('status', '!=', UserStatus::Disabled->value);
    }

    /** P4: whether an account is not disabled (a story page for a producer). */
    public function isEnabled(string $id): bool
    {
        return User::query()->whereKey($id)->where('status', '!=', UserStatus::Disabled->value)->exists();
    }

    /**
     * CH-010 (K5): people's IANA time zones (null where none is set yet).
     *
     * @param  list<string>  $ids
     * @return array<string, string|null> keyed by id
     */
    public function timeZones(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $zones = [];
        foreach (User::query()->whereIn('id', array_values(array_unique($ids)))->get(['id', 'time_zone']) as $user) {
            $zones[$user->id] = $user->time_zone;
        }

        return $zones;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, AccountRef> keyed by id
     */
    public function summaries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $refs = [];
        foreach (self::withShownName()->whereIn('users.id', array_values(array_unique($ids)))->get() as $user) {
            $refs[$user->id] = self::ref($user);
        }

        return $refs;
    }

    /**
     * Users with their profile's display name (one left join; a profile is optional), for the
     * one name rule (CH-007 F5).
     *
     * @return Builder<User>
     */
    private static function withShownName(): Builder
    {
        return User::query()
            ->select('users.*', 'profiles.display_name as profile_display_name')
            ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id');
    }

    private static function ref(User $user): AccountRef
    {
        $display = $user->getAttribute('profile_display_name');

        return new AccountRef(
            $user->id,
            $user->email,
            PersonName::pick(is_string($display) ? $display : null, $user->name),
            $user->locale->value,
            $user->isDisabled(),
            $user->name,
        );
    }
}

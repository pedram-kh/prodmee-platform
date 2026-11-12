<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;

/**
 * The Identity domain's service for other domains (P1-02, P1 = A): find accounts, create an
 * invited account, and read names and emails by id. Other domains never touch `users` directly.
 */
final class Accounts
{
    public function find(string $email): ?AccountRef
    {
        $user = User::query()->where('email', User::normaliseEmail($email))->first();

        return $user === null ? null : self::ref($user);
    }

    public function findById(string $id): ?AccountRef
    {
        $user = User::query()->find($id);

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

        return [self::ref($user), $user->wasRecentlyCreated];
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
        foreach (User::query()->whereIn('id', array_values(array_unique($ids)))->get() as $user) {
            $refs[$user->id] = self::ref($user);
        }

        return $refs;
    }

    private static function ref(User $user): AccountRef
    {
        return new AccountRef($user->id, $user->email, $user->name, $user->locale->value, $user->isDisabled());
    }
}

<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\ProfileVisibility;
use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\ProfileCredit;
use App\Domain\Identity\Models\ProfileLocation;
use App\Domain\Identity\Models\ProfileRole;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Services\Files;
use Illuminate\Support\Facades\DB;

/**
 * Profiles, as the Identity HTTP layer and other domains read them (STANDARDS §5.1). The caller
 * decides who may see what (ProfilePolicy here; the member-list rule in Tenancy, C1).
 */
final class Profiles
{
    public const PHOTO = 'profile_photo';

    public function __construct(private readonly Files $files) {}

    /** The whole profile of a user, or null when the user does not exist. */
    public function document(string $userId): ?ProfileDocument
    {
        $user = User::query()->find($userId);
        if (! $user instanceof User) {
            return null;
        }
        $profile = Profile::query()->with(['roles', 'locations', 'credits'])->where('user_id', $userId)->first();
        if (! $profile instanceof Profile) {
            return new ProfileDocument($userId, false, $user->name, null, null, null, ProfileVisibility::Private->value,
                [], [], self::links([]), [], [], [], null);
        }

        return new ProfileDocument(
            $userId,
            true,
            $profile->display_name,
            $profile->headline,
            $profile->bio,
            $profile->availability_note,
            $profile->visibility->value,
            $profile->languages,
            $profile->skills,
            self::links($profile->links),
            array_values($profile->roles->map(fn (ProfileRole $r) => $r->label)->all()),
            array_values($profile->locations->map(fn (ProfileLocation $l) => ['country' => $l->country, 'city' => $l->city])->all()),
            array_values($profile->credits->map(fn (ProfileCredit $c) => [
                'title' => $c->title, 'role' => $c->role, 'year' => $c->year, 'source' => $c->source, 'verified' => $c->verified,
            ])->all()),
            $this->files->imageUrls(self::PHOTO, $profile->photo_file_id),
        );
    }

    /** The profile row of a user, or an unsaved private one (for the policy). */
    public function forPolicy(string $userId): Profile
    {
        return Profile::query()->where('user_id', $userId)->first()
            ?? new Profile(['user_id' => $userId, 'visibility' => ProfileVisibility::Private->value]);
    }

    /**
     * Cards for many users in a fixed number of queries (the Team list, P1-04 test 29).
     *
     * @param  list<string>  $userIds
     * @return array<string, ProfileCard>
     */
    public function cards(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $names = User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();
        $profiles = Profile::query()->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $profileIds = array_values($profiles->pluck('id')->all());
        $roles = ProfileRole::query()->whereIn('profile_id', $profileIds)->where('position', 0)->pluck('label', 'profile_id')->all();
        $locations = ProfileLocation::query()->whereIn('profile_id', $profileIds)->orderBy('position')->get()->groupBy('profile_id');
        $credits = ProfileCredit::query()->whereIn('profile_id', $profileIds)->groupBy('profile_id')
            ->selectRaw('profile_id, count(*) as n')->pluck('n', 'profile_id')->all();
        /** @var list<string> $photoIds */
        $photoIds = array_values(array_filter($profiles->pluck('photo_file_id')->all(), 'is_string'));
        $photos = $this->files->imageUrlsMany(self::PHOTO, $photoIds);

        $cards = [];
        foreach ($userIds as $userId) {
            $name = $names[$userId] ?? null;
            if (! is_string($name)) {
                continue;
            }
            $profile = $profiles->get($userId);
            if (! $profile instanceof Profile) {
                $cards[$userId] = new ProfileCard($userId, $name, null, null, [], [], 0, null, null);

                continue;
            }
            $role = $roles[$profile->id] ?? null;
            $count = $credits[$profile->id] ?? 0;
            $cards[$userId] = new ProfileCard(
                $userId,
                PersonName::pick($profile->display_name, $name),
                $profile->headline,
                is_string($role) ? $role : null,
                self::locationsOf($locations->get($profile->id)),
                $profile->languages,
                is_numeric($count) ? (int) $count : 0,
                $profile->availability_note,
                $profile->photo_file_id === null ? null : ($photos[$profile->photo_file_id] ?? null),
            );
        }

        return $cards;
    }

    /**
     * A new photo is ready (registered with Files): it becomes the profile's photo, creating the
     * profile from the account name if none exists, and the previous photo is soft-deleted.
     */
    public function photoReady(string $fileId, string $userId): void
    {
        $previous = DB::transaction(function () use ($fileId, $userId): ?string {
            $profile = Profile::query()->where('user_id', $userId)->lockForUpdate()->first();
            if (! $profile instanceof Profile) {
                $user = User::query()->findOrFail($userId);
                $profile = new Profile(['user_id' => $userId, 'display_name' => $user->name]);
            }
            $previous = $profile->photo_file_id;
            $profile->photo_file_id = $fileId;
            $profile->save();

            return $previous;
        });
        if ($previous !== null && $previous !== $fileId) {
            $this->files->remove(self::PHOTO, $previous);
        }
    }

    /** Removes the profile's photo; the file is soft-deleted (pruned after 30 days, C2). */
    public function removePhoto(string $userId): void
    {
        $profile = Profile::query()->where('user_id', $userId)->first();
        $previous = $profile?->photo_file_id;
        if ($profile === null || $previous === null) {
            return;
        }
        $profile->photo_file_id = null;
        $profile->save();
        $this->files->remove(self::PHOTO, $previous);
    }

    /**
     * Which of these files are some profile's photo (files:prune never removes them, C2).
     *
     * @param  list<string>  $fileIds
     * @return list<string>
     */
    public function photosInUse(array $fileIds): array
    {
        /** @var list<string> $ids */
        $ids = Profile::query()->whereIn('photo_file_id', $fileIds)->pluck('photo_file_id')->all();

        return $ids;
    }

    /** @return list<array{country: string, city: string|null}> */
    private static function locationsOf(mixed $rows): array
    {
        $out = [];
        foreach (is_iterable($rows) ? $rows : [] as $row) {
            if ($row instanceof ProfileLocation) {
                $out[] = ['country' => $row->country, 'city' => $row->city];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $links
     * @return array<string, string|null>
     */
    private static function links(array $links): array
    {
        $out = [];
        foreach (ProfileDocument::LINK_KEYS as $key) {
            $value = $links[$key] ?? null;
            $out[$key] = is_string($value) && $value !== '' ? $value : null;
        }

        return $out;
    }
}

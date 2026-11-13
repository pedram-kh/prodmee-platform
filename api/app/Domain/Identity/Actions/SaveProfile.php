<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\ProfileCredit;
use App\Domain\Identity\Models\ProfileLocation;
use App\Domain\Identity\Models\ProfileRole;
use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use Illuminate\Support\Facades\DB;

/**
 * Saves a whole profile in one transaction (P9 = A): the profile row, then its own roles, locations
 * and credits are replaced. The deletes name this profile's id only (STANDARDS §2.5; test
 * "saving replaces only my own roles, locations and credits"). Credits are always manual and
 * unverified (D2): neither is taken from the request.
 */
final class SaveProfile
{
    public function __construct(private readonly Activity $activity) {}

    /**
     * @param  array{displayName: string, headline: string|null, bio: string|null, availability: string|null, visibility: string, languages: list<string>, skills: list<string>, links: array<string, string|null>, roles: list<string>, locations: list<array{country: string, city: string|null}>, credits: list<array{title: string, role: string, year: int|null}>}  $data
     */
    public function __invoke(string $userId, array $data): void
    {
        DB::transaction(function () use ($userId, $data): void {
            $profile = Profile::query()->where('user_id', $userId)->lockForUpdate()->first() ?? new Profile(['user_id' => $userId]);
            // Before the first save the profile is private (P8 = A).
            $before = $profile->exists ? $profile->visibility->value : 'private';
            if ($before !== $data['visibility']) {
                $this->activity->account(ActivityEvent::ProfileVisibilityChanged, $userId, $userId, ['from' => $before, 'to' => $data['visibility']]);
            }
            $profile->fill([
                'display_name' => $data['displayName'],
                'headline' => $data['headline'],
                'bio' => $data['bio'],
                'availability_note' => $data['availability'],
                'visibility' => $data['visibility'],
                'languages' => $data['languages'],
                'skills' => $data['skills'],
                'links' => array_filter($data['links'], fn (?string $url) => $url !== null && $url !== ''),
            ])->save();

            ProfileRole::query()->where('profile_id', $profile->id)->delete();
            ProfileLocation::query()->where('profile_id', $profile->id)->delete();
            ProfileCredit::query()->where('profile_id', $profile->id)->delete();

            foreach ($data['roles'] as $position => $label) {
                ProfileRole::query()->create(['profile_id' => $profile->id, 'label' => $label, 'position' => $position]);
            }
            foreach ($data['locations'] as $position => $location) {
                ProfileLocation::query()->create(['profile_id' => $profile->id, 'country' => $location['country'], 'city' => $location['city'], 'position' => $position]);
            }
            foreach ($data['credits'] as $position => $credit) {
                ProfileCredit::query()->create(['profile_id' => $profile->id, 'title' => $credit['title'], 'role' => $credit['role'], 'year' => $credit['year'], 'position' => $position]);
            }
        });
    }
}

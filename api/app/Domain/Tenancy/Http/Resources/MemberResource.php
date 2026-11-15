<?php

namespace App\Domain\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member of the current company. `id` is the membership id. `profile` is the member's card:
 * shown to colleagues whatever the profile's visibility (P1-04 P7 = A; externals never list
 * members, C1); `photo` holds short-lived image URLs. `accountDisabled` (P2-01 walk F8): Prodmee
 * disabled the person's account from the admin console, so they cannot sign in anywhere; a marker
 * only (no reason); the membership's own status is unchanged.
 *
 * @property-read MemberView $resource
 */
final class MemberResource extends JsonResource
{
    /** @return array{id: string, user: array{id: string, name: string, email: string}, role: string, status: string, accountDisabled: bool, jobTitle: string|null, profile: array{displayName: string, headline: string|null, primaryRole: string|null, locations: list<array{country: string, city: string|null}>, languages: list<string>, creditCount: int, availability: string|null, photo: array{sm: string, lg: string}|null}|null} */
    public function toArray(Request $request): array
    {
        $view = $this->resource;
        $membership = $view->membership;

        return [
            'id' => $membership->id,
            'user' => [
                'id' => $membership->user_id,
                'name' => $view->account->name ?? '',
                'email' => $view->account->email ?? '',
            ],
            'role' => $membership->role->value,
            'status' => $membership->status->value,
            'accountDisabled' => $view->account->disabled ?? false,
            'jobTitle' => $membership->job_title,
            'profile' => $view->card === null ? null : [
                'displayName' => $view->card->displayName,
                'headline' => $view->card->headline,
                'primaryRole' => $view->card->primaryRole,
                'locations' => $view->card->locations,
                'languages' => $view->card->languages,
                'creditCount' => $view->card->creditCount,
                'availability' => $view->card->availability,
                'photo' => $view->card->photo?->toArray(),
            ],
        ];
    }
}

<?php

namespace App\Domain\Identity\Http\Resources;

use App\Domain\Identity\Services\ProfileDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A profile. `saved` is false until the person saves one (the values then come from the account).
 * `photo` holds short-lived URLs of the 128px (`sm`) and 512px (`lg`) images.
 *
 * @property-read ProfileDocument $resource
 */
final class ProfileResource extends JsonResource
{
    public function __construct(ProfileDocument $document)
    {
        parent::__construct($document);
    }

    /**
     * @return array{userId: string, saved: bool, displayName: string, headline: string|null, bio: string|null, availability: string|null, visibility: string, languages: list<string>, skills: list<string>, links: array{imdb: string|null, linkedin: string|null, instagram: string|null, facebook: string|null, vimeo: string|null, website: string|null}, roles: list<string>, locations: list<array{country: string, city: string|null}>, credits: list<array{title: string, role: string, year: int|null, source: string, verified: bool}>, photo: array{sm: string, lg: string}|null}
     */
    public function toArray(Request $request): array
    {
        $d = $this->resource;

        return [
            'userId' => $d->userId,
            'saved' => $d->saved,
            'displayName' => $d->displayName,
            'headline' => $d->headline,
            'bio' => $d->bio,
            'availability' => $d->availability,
            'visibility' => $d->visibility,
            'languages' => $d->languages,
            'skills' => $d->skills,
            'links' => [
                'imdb' => $d->links['imdb'] ?? null,
                'linkedin' => $d->links['linkedin'] ?? null,
                'instagram' => $d->links['instagram'] ?? null,
                'facebook' => $d->links['facebook'] ?? null,
                'vimeo' => $d->links['vimeo'] ?? null,
                'website' => $d->links['website'] ?? null,
            ],
            'roles' => $d->roles,
            'locations' => $d->locations,
            'credits' => $d->credits,
            'photo' => $d->photo?->toArray(),
        ];
    }
}

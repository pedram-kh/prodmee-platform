<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Actions\CreateProject;
use App\Domain\Tenancy\Services\Companies;

/**
 * The Slate's door for Content (P4 run 2, P8 = A): an accepted deal becomes a development project in
 * the offer's company. Called only inside setter S10 (the writer's accept), in that company.
 */
final class DealProjects
{
    public function __construct(private readonly CreateProject $create, private readonly Companies $companies) {}

    /**
     * @param  array{title: string, format: string, genre: string|null, language: string, logline: string, tagline: string|null, concept: string|null, why_now: string|null, references_text: string|null}  $story
     * @return string the project's id
     */
    public function create(array $story, string $storyId, ?string $authorId, string $writerUserId, string $note): string
    {
        $member = $this->firstPerson($authorId) ?? throw new \LogicException('A company always has an active owner.');
        $fields = $story + ['notes' => $note];

        return $this->create->fromDeal($fields, $storyId, $member, $writerUserId)->id;
    }

    /** The offer's author if still an active owner, admin or member; otherwise the first active owner (P8). */
    private function firstPerson(?string $authorId): ?string
    {
        if ($authorId !== null && in_array($this->companies->activeRoles([$authorId])[$authorId] ?? null, ['owner', 'admin', 'member'], true)) {
            return $authorId;
        }

        return $this->companies->firstActiveOwner();
    }
}

<?php

namespace App\Domain\Content\Sicala;

use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Content\Services\ContentLists;
use App\Domain\Identity\Services\Accounts;
use App\Domain\Sicala\Services\ToolContext;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Str;

/**
 * What Sícala's content tools share (P4 run 3, P12, Q6). The writer's tools run only in the Content
 * door (no company) on the writer's own rows; the producer's only in the company door, for internal
 * people (owner, admin, member; never an external or a partner), inside the current company.
 */
final class ContentTools
{
    public const EMPTY = '—';

    public function __construct(
        private readonly Accounts $accounts,
        private readonly ContentLists $lists,
        private readonly CurrentCompany $current,
    ) {}

    /** The signed-in writer, only in the Content door. */
    public function writer(ToolContext $context): ?WriterProfile
    {
        if ($context->door() !== 'content') {
            return null;
        }

        return WriterProfile::query()->where('user_id', $context->userId)->first();
    }

    /** One of the writer's own stories, or null (another writer's, or a made-up id, are the same). */
    public function ownStory(WriterProfile $writer, mixed $id): ?Story
    {
        if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }
        $story = Story::query()->where('writer_id', $writer->id)->whereKey(strtolower($id))->first();
        $story?->setRelation('writer', $writer);

        return $story;
    }

    /** An internal person of the current company (the producer's Content routes' rule, Q5). */
    public function internal(ToolContext $context): bool
    {
        return $context->door() === 'company'
            && $this->current->id() === $context->companyId
            && $this->current->partnerGrant() === null
            && in_array($context->role, ['owner', 'admin', 'member'], true);
    }

    /** Owners and admins make offers (P7 = A, P12). */
    public function dealMaker(ToolContext $context): bool
    {
        return $this->internal($context) && in_array($context->role, ['owner', 'admin'], true);
    }

    public function locale(ToolContext $context): string
    {
        return $this->accounts->findById($context->userId)->locale ?? 'en';
    }

    /**
     * A story's format and genre by their names in the content lists (V4), in the person's language.
     *
     * @return array{format: string|null, genre: string|null}
     */
    public function names(Story $story, string $locale): array
    {
        return ['format' => $this->lists->name('format', $story->format, $locale), 'genre' => $this->lists->name('genre', $story->genre, $locale)];
    }
}

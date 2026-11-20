<?php

namespace App\Domain\Identity\Sicala\Tools;

use App\Domain\Identity\Services\Profiles;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * Read the person's own profile (P1-06, C6): the same document GET /me/profile returns, without
 * photo URLs. Anyone signed in, in either door.
 */
final class GetMyProfile implements Tool
{
    public function __construct(private readonly Profiles $profiles) {}

    public function name(): string
    {
        return 'get_my_profile';
    }

    public function description(): string
    {
        return "Read the person's own Prodmee profile: display name, headline, bio, availability, visibility, languages, skills, roles, locations, links and credits.";
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
    }

    public function rules(): array
    {
        return [];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Read;
    }

    public function doors(): array
    {
        return ['company', 'personal'];
    }

    public function allowed(ToolContext $context): bool
    {
        return true;
    }

    /** P2-06 (DC-2): nothing beyond allowed() and run()'s own checks for this tool. */
    public function authorize(array $arguments, ToolContext $context): ?string
    {
        return null;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return [];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        $doc = $this->profiles->document($context->userId);
        if ($doc === null) {
            return ['profile' => null];
        }

        return ['profile' => [
            'displayName' => $doc->displayName,
            'headline' => $doc->headline,
            'bio' => $doc->bio,
            'availability' => $doc->availability,
            'visibility' => $doc->visibility,
            'languages' => $doc->languages,
            'skills' => $doc->skills,
            'roles' => $doc->roles,
            'locations' => $doc->locations,
            'links' => $doc->links,
            'credits' => array_map(fn (array $c): array => ['title' => $c['title'], 'role' => $c['role'], 'year' => $c['year']], $doc->credits),
            'saved' => $doc->saved,
        ]];
    }
}

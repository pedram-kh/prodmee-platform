<?php

namespace Tests\Fixtures\Sicala;

use App\Domain\Sicala\Services\OpensPage;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * A test-only read tool that opens a page (P2-06 C-S1, DC-9): the stream's `link` comes from here.
 * Bound in place of GetMyProfile, so it answers to that name.
 */
final class PageLink implements OpensPage, Tool
{
    public function name(): string
    {
        return 'get_my_profile';
    }

    public function description(): string
    {
        return 'Test only.';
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
        return ['company'];
    }

    public function allowed(ToolContext $context): bool
    {
        return true;
    }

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
        return ['route' => 'board'];
    }

    /** @return array{route: string, params: array<string, string>, label: string} */
    public function link(array $result): array
    {
        return ['route' => 'board', 'params' => [], 'label' => 'Board'];
    }
}

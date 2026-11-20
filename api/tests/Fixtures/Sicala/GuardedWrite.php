<?php

namespace Tests\Fixtures\Sicala;

use App\Domain\Sicala\Services\Tool;
use App\Domain\Sicala\Services\ToolContext;
use App\Domain\Sicala\Services\ToolRisk;

/**
 * A test-only write tool (P2-06 C-S1): authorize() refuses while $refuse is set, and summary()
 * renders from $current, so a test can change both between the card and the confirm. It is bound in
 * place of InviteMember (the activity log names only real tools), so it answers to that name.
 */
final class GuardedWrite implements Tool
{
    public static ?string $refuse = null;

    public static string $current = 'Old title';

    public static int $runs = 0;

    public function name(): string
    {
        return 'invite_member';
    }

    public function description(): string
    {
        return 'Test only.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => ['title' => ['type' => 'string']], 'required' => ['title']];
    }

    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:50']];
    }

    public function risk(): ToolRisk
    {
        return ToolRisk::Write;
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
        return self::$refuse;
    }

    public function summary(array $arguments, ToolContext $context): array
    {
        return ['title' => self::$current.' → '.(is_string($arguments['title'] ?? null) ? $arguments['title'] : '')];
    }

    public function run(array $arguments, ToolContext $context): array
    {
        self::$runs++;
        self::$current = is_string($arguments['title'] ?? null) ? $arguments['title'] : '';

        return ['title' => self::$current];
    }
}

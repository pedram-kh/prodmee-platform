<?php

namespace App\Domain\Sicala\Support;

/**
 * Where a conversation lives (P1-06, D7; the C-or-P rule): a company conversation (scope C, inside
 * the current company, with the person's role there) or a personal one (scope U). P4 run 3: a
 * personal conversation is either the personal door's or the Content door's (`door` = `content`,
 * the writer's Sícala, Q6: no company at all); both are the person's own (scope U, the personal cap).
 */
final readonly class Scope
{
    /** @param  'company'|'personal'|'content'  $door */
    private function __construct(
        public string $userId,
        public ?string $companyId,
        public ?string $role,
        public string $door,
    ) {}

    public static function company(string $userId, string $companyId, string $role): self
    {
        return new self($userId, $companyId, $role, 'company');
    }

    public static function personal(string $userId): self
    {
        return new self($userId, null, null, 'personal');
    }

    /** P4 run 3: the writer's Sícala in the Content door (no company). */
    public static function content(string $userId): self
    {
        return new self($userId, null, null, 'content');
    }

    public function isContent(): bool
    {
        return $this->door === 'content';
    }

    public function isCompany(): bool
    {
        return $this->companyId !== null;
    }

    public function kind(): string
    {
        return $this->isCompany() ? 'company' : 'user';
    }
}

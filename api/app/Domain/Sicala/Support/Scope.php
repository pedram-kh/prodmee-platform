<?php

namespace App\Domain\Sicala\Support;

/**
 * Where a conversation lives (P1-06, D7; the C-or-P rule): a company conversation (scope C, inside
 * the current company, with the person's role there) or a personal one (scope U).
 */
final readonly class Scope
{
    private function __construct(
        public string $userId,
        public ?string $companyId,
        public ?string $role,
    ) {}

    public static function company(string $userId, string $companyId, string $role): self
    {
        return new self($userId, $companyId, $role);
    }

    public static function personal(string $userId): self
    {
        return new self($userId, null, null);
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

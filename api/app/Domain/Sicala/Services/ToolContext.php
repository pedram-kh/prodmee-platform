<?php

namespace App\Domain\Sicala\Services;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who a tool runs as, and where (P1-06, D3): the signed-in person, inside the current company (a
 * company conversation) or with none (personal). A tool never runs with more rights than this.
 */
final readonly class ToolContext
{
    public function __construct(
        public Authenticatable $user,
        public string $userId,
        public ?string $companyId,
        public ?string $role,
    ) {}

    public function door(): string
    {
        return $this->companyId === null ? 'personal' : 'company';
    }
}

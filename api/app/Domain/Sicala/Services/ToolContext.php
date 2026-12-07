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
        /** P2-06 C-S5: the conversation the call comes from (place_file reads its files only). */
        public ?string $conversationId = null,
        /** P4 run 3: the Content door (the writer's Sícala; never with a company). */
        public bool $content = false,
    ) {}

    public function inConversation(string $conversationId): self
    {
        return new self($this->user, $this->userId, $this->companyId, $this->role, $conversationId, $this->content);
    }

    /** @return 'company'|'personal'|'content' */
    public function door(): string
    {
        if ($this->companyId !== null) {
            return 'company';
        }

        return $this->content ? 'content' : 'personal';
    }
}

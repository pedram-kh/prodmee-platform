<?php

namespace App\Domain\Slate\Http\Resources;

/** A pending co-production invitation, as C9 allows the partner to see it before deciding. */
final readonly class PartnerInvitationView
{
    /**
     * @param  array{id: string, name: string}  $ownerCompany
     * @param  array{id: string, name: string}|null  $invitedBy
     */
    public function __construct(
        public string $id,
        public array $ownerCompany,
        public string $projectTitle,
        public ?array $invitedBy,
        public string $access,
        public string $invitedAt,
    ) {}
}

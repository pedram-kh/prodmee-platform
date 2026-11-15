<?php

namespace App\Support\Tenancy;

/**
 * An active partnership on one project, as read by PartnerAccess (P2-02 half 2, C1, C2): the owner
 * company, the project, the partner company and the access granted. Built only from a
 * `project_companies` row that is active, of an active owner company.
 */
final readonly class PartnerGrant
{
    public function __construct(
        public string $grantId,
        public string $ownerCompanyId,
        public string $projectId,
        public string $partnerCompanyId,
        /** read | edit */
        public string $access,
    ) {}

    public function edits(): bool
    {
        return $this->access === 'edit';
    }
}

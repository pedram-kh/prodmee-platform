<?php

namespace App\Domain\Platform\Services;

/** The notification types (P1-05, D5). `data` may carry only the keys listed here, as codes. */
enum NotificationType: string
{
    case InvitationAccepted = 'invitation_accepted';
    case RoleChanged = 'role_changed';
    case MembershipDisabled = 'membership_disabled';
    case MembershipEnabled = 'membership_enabled';
    case AddedToCompany = 'added_to_company';
    // P1-06 (P4 = A): a company's Sícala spend reached 80% of its monthly cap.
    case SicalaUsageWarning = 'sicala_usage_warning';
    // P1-07 (P9 = A): owners are told when Prodmee suspends or reactivates their company (they
    // cannot open its activity while it is suspended), and when a member leaves (TD-022).
    case CompanySuspended = 'company_suspended';
    case CompanyReactivated = 'company_reactivated';
    case MemberLeft = 'member_left';
    // P2-02 (D13): someone put you on a project; `project` is its id (the title is not stored).
    case AddedToProject = 'added_to_project';
    // CH-008 (P3 = A): you joined a group that is already on projects; told once, with how many
    // (`projects`, a count). Adding a group to a project tells its people added_to_project instead.
    case AddedToGroup = 'added_to_group';
    // P2-02 half 2 (D13, P17 = A, P20 = A): partnerships, both ways. `project` is the owner's project
    // id (no title is stored); the company named is the other side, except a decline (P6: no name).
    // P2-02 half 2 walk G4: `company` is the recipient's own company, where the notification opens.
    case CoproductionInvited = 'coproduction_invited';
    case CoproductionAccepted = 'coproduction_accepted';
    case CoproductionDeclined = 'coproduction_declined';
    case CoproductionRemoved = 'coproduction_removed';
    case CoproductionLeft = 'coproduction_left';
    case CoproductionArchived = 'coproduction_archived';
    case CoproductionRestored = 'coproduction_restored';
    // P3 (P11 = A): the greenlight committee. `project` is the project's id (no title is stored), as
    // for added_to_project; `stage` and `outcome` are codes.
    case GreenlightVoteNeeded = 'greenlight_vote_needed';
    case GreenlightDecided = 'greenlight_decided';
    case GreenlightNeedsDevelopment = 'greenlight_needs_development';
    case GreenlightApproverNamed = 'greenlight_approver_named';
    case GreenlightCommitteeAdded = 'greenlight_committee_added';

    /** @return array<string, list<string>|'uuid'|'count'> data key => allowed values, 'uuid' for an id, or 'count' (a whole number 0–100000) */
    public function data(): array
    {
        $roles = ['owner', 'admin', 'member', 'external'];

        return match ($this) {
            self::RoleChanged, self::AddedToCompany, self::InvitationAccepted => ['role' => $roles],
            self::AddedToProject => ['project' => 'uuid'],
            self::AddedToGroup => ['group' => 'uuid', 'projects' => 'count'],
            self::CoproductionAccepted, self::CoproductionDeclined, self::CoproductionLeft,
            self::CoproductionInvited, self::CoproductionRemoved, self::CoproductionArchived, self::CoproductionRestored => ['project' => 'uuid', 'company' => 'uuid'],
            self::GreenlightVoteNeeded => ['project' => 'uuid', 'stage' => ['initial', 'gutcheck', 'quadrant', 'committee']],
            self::GreenlightDecided => ['project' => 'uuid', 'stage' => ['initial', 'gutcheck', 'quadrant', 'committee'], 'outcome' => ['greenlit', 'passed']],
            self::GreenlightNeedsDevelopment => ['project' => 'uuid'],
            self::GreenlightApproverNamed => ['project' => 'uuid', 'stage' => ['initial', 'gutcheck']],
            default => [],
        };
    }

    /** @return array{in_app: bool, email: bool} */
    public function defaults(): array
    {
        /** @var array{in_app: bool, email: bool} */
        return config('prodmee.notifications.types.'.$this->value);
    }
}

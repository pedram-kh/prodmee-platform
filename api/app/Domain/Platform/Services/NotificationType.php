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

    /** @return array<string, list<string>> data key => allowed values */
    public function data(): array
    {
        $roles = ['owner', 'admin', 'member', 'external'];

        return match ($this) {
            self::RoleChanged, self::AddedToCompany, self::InvitationAccepted => ['role' => $roles],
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

<?php

namespace App\Domain\Platform\Services;

/**
 * Every recorded event (P1-05, D3), the table(s) it goes to and the properties it may carry.
 * Properties are codes, ids, numbers and booleans only: never a name, an email, a token or free
 * text, so an activity row never needs rewriting when a person is erased (D2).
 *
 * A property rule is one of: 'enum:a,b,c' · 'list:a,b,c' (a list of those values) · 'int' · 'bool'.
 */
enum ActivityEvent: string
{
    case SignedIn = 'auth.signed_in';
    case SignInFailed = 'auth.sign_in_failed';
    case Locked = 'auth.locked';
    case SignedOut = 'auth.signed_out';
    case AccountDisabled = 'auth.disabled';
    case CompanyCreated = 'company.created';
    case CompanySettingsChanged = 'company.settings_changed';
    case CompanyLogoChanged = 'company.logo_changed';
    case InvitationCreated = 'invitation.created';
    case InvitationResent = 'invitation.resent';
    case InvitationRevoked = 'invitation.revoked';
    case InvitationAccepted = 'invitation.accepted';
    case MemberRoleChanged = 'member.role_changed';
    case MemberDisabled = 'member.disabled';
    case MemberEnabled = 'member.enabled';
    case ProfileVisibilityChanged = 'profile.visibility_changed';
    case FlagChanged = 'flag.changed';

    private const ROLES = 'enum:owner,admin,member,external';

    /** @return list<'company'|'account'|'platform'> */
    public function tables(): array
    {
        return match ($this) {
            self::SignedIn, self::SignInFailed, self::Locked, self::SignedOut, self::AccountDisabled,
            self::ProfileVisibilityChanged => ['account'],
            self::FlagChanged => ['company', 'platform'],
            default => ['company'],
        };
    }

    /** @return array<string, string> property => rule */
    public function properties(): array
    {
        return match ($this) {
            self::SignInFailed => ['reason' => 'enum:wrong_code,expired,already_used,code_not_valid'],
            self::AccountDisabled => ['tokens_revoked' => 'int'],
            self::CompanySettingsChanged => ['fields' => 'list:name,default_locale,default_currency'],
            self::CompanyLogoChanged => ['change' => 'enum:set,removed'],
            self::InvitationCreated, self::InvitationResent, self::InvitationRevoked, self::InvitationAccepted => ['role' => self::ROLES],
            self::MemberRoleChanged => ['from' => self::ROLES, 'to' => self::ROLES],
            self::ProfileVisibilityChanged => ['from' => 'enum:public,connections,private', 'to' => 'enum:public,connections,private'],
            self::FlagChanged => ['flag' => 'enum:mail.outbound', 'from' => 'bool', 'to' => 'bool'],
            default => [],
        };
    }

    /** @return list<string> event codes recorded in this table, for filters */
    public static function codesFor(string $table): array
    {
        return array_values(array_map(
            fn (self $e) => $e->value,
            array_filter(self::cases(), fn (self $e) => in_array($table, $e->tables(), true)),
        ));
    }
}

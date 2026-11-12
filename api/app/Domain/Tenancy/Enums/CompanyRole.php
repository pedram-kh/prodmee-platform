<?php

namespace App\Domain\Tenancy\Enums;

/** A member's role in one company (architecture §7). */
enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case External = 'external';

    /** Owners and admins manage members, invitations and settings (P7 = A). */
    public function manages(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }

    /**
     * Whether someone with this role may grant, change or remove the given role:
     * owners anything, admins anything except owner (D4).
     */
    public function mayHandle(self $target): bool
    {
        return match ($this) {
            self::Owner => true,
            self::Admin => $target !== self::Owner,
            default => false,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}

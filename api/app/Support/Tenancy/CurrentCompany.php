<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Str;
use LogicException;

/**
 * The company the current request or job works in (P1-02, D3; architecture §6).
 *
 * Bound with scoped(): the queue worker forgets it before every job, and Octane between requests.
 * It is written only by the setters listed in docs/security/tenancy.md (an arch test enforces it):
 * enterAsMember() by the SetCurrentCompany middleware, runAs() by WithCompany, console commands and
 * allowlisted cross-tenant actions, asPartner() by PartnerWrite (S7, P2-02 half 2).
 */
final class CurrentCompany
{
    private ?string $companyId = null;

    private ?string $membershipId = null;

    private ?string $role = null;

    /** The signed-in member's user id, set with the membership (P2-02: the project access rule). */
    private ?string $userId = null;

    /** Inside setter S7 only: the grant, and the person's role at the partner (C1). */
    private ?PartnerGrant $partnerGrant = null;

    private ?string $partnerRole = null;

    /** The role inside setter S7: no internal check accepts it (C1). */
    public const PARTNER = 'partner';

    public function id(): ?string
    {
        return $this->companyId;
    }

    /** The current company id; throws when there is none (fail closed). */
    public function require(): string
    {
        return $this->companyId ?? throw new NoCurrentCompany;
    }

    /** The signed-in member's membership id, when set by the middleware. */
    public function membershipId(): ?string
    {
        return $this->membershipId;
    }

    /** The signed-in member's user id in the current company, when set by the middleware or a stream. */
    public function userId(): ?string
    {
        return $this->userId;
    }

    /** The signed-in member's role in the current company, when set by the middleware. */
    public function role(): ?string
    {
        return $this->role;
    }

    /** Inside setter S7: the active grant the write runs under; null everywhere else. */
    public function partnerGrant(): ?PartnerGrant
    {
        return $this->partnerGrant;
    }

    /** Inside setter S7: the person's role at the partner company (owner, admin, member); null elsewhere. */
    public function partnerRole(): ?string
    {
        return $this->partnerRole;
    }

    /** Setter S1 (SetCurrentCompany only): the membership has already been checked. */
    public function enterAsMember(string $companyId, string $membershipId, string $role, string $userId): void
    {
        $this->companyId = self::uuid($companyId);
        $this->membershipId = $membershipId;
        $this->role = $role;
        $this->userId = $userId;
    }

    /**
     * Setters S2–S4: run the callback in the given company, or explicitly in none (null), and
     * restore the previous state afterwards, also when the callback throws.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(?string $companyId, Closure $callback): mixed
    {
        if ($this->partnerGrant !== null) {
            throw new LogicException('runAs is refused inside asPartner (setter S7).');
        }
        $previous = [$this->companyId, $this->membershipId, $this->role, $this->userId];
        $this->companyId = $companyId === null ? null : self::uuid($companyId);
        $this->membershipId = null;
        $this->role = null;
        $this->userId = null;

        try {
            return $callback();
        } finally {
            [$this->companyId, $this->membershipId, $this->role, $this->userId] = $previous;
        }
    }

    /**
     * Setter S7 (PartnerWrite only, P2-02 half 2, C1): for one partner write, after the grant was
     * re-read inside the write's transaction. Enters the owner company with role 'partner', keeps
     * the person's membership id and user id, and their role at the partner as partnerRole().
     * Must be entered from the partner company (the grant's); nesting is refused.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function asPartner(PartnerGrant $grant, Closure $callback): mixed
    {
        if ($this->partnerGrant !== null) {
            throw new LogicException('asPartner cannot be nested (setter S7).');
        }
        if ($this->companyId !== $grant->partnerCompanyId || $this->role === null || $this->userId === null) {
            throw new CompanyMismatch('asPartner must start in the partner company of the grant, for a signed-in member.');
        }
        $previous = [$this->companyId, $this->role];
        $this->partnerRole = $this->role;
        $this->companyId = self::uuid($grant->ownerCompanyId);
        $this->role = self::PARTNER;
        $this->partnerGrant = $grant;

        try {
            return $callback();
        } finally {
            [$this->companyId, $this->role] = $previous;
            $this->partnerGrant = null;
            $this->partnerRole = null;
        }
    }

    public function clear(): void
    {
        $this->partnerGrant = null;
        $this->partnerRole = null;
        $this->companyId = null;
        $this->membershipId = null;
        $this->role = null;
        $this->userId = null;
    }

    private static function uuid(string $id): string
    {
        if (! Str::isUuid($id)) {
            throw new CompanyMismatch('The company id is not a UUID.');
        }

        return strtolower($id);
    }
}

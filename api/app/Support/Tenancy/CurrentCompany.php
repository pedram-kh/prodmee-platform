<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Str;

/**
 * The company the current request or job works in (P1-02, D3; architecture §6).
 *
 * Bound with scoped(): the queue worker forgets it before every job, and Octane between requests.
 * It is written only by the setters listed in docs/security/tenancy.md (an arch test enforces it):
 * enterAsMember() by the SetCurrentCompany middleware, runAs() by WithCompany, console commands and
 * allowlisted cross-tenant actions.
 */
final class CurrentCompany
{
    private ?string $companyId = null;

    private ?string $membershipId = null;

    private ?string $role = null;

    /** The signed-in member's user id, set with the membership (P2-02: the project access rule). */
    private ?string $userId = null;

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

    public function clear(): void
    {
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

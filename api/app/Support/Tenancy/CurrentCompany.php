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
 * allowlisted cross-tenant actions, asPartner() by PartnerWrite (S7, P2-02 half 2), asPublicReader()
 * by PublicPages (S8, P2-04), asFeedReader() by CalendarFeeds (S9, CH-010), asWriter() by WriterWrite
 * (S10, P4 run 2).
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

    /** Inside setter S8 only: a public page's read; every write is refused (P2-04, DA-T4). */
    private bool $publicRead = false;

    /** Inside setter S9 only: a calendar feed's read as its person; every write is refused (CH-010). */
    private bool $feedRead = false;

    /** Inside setter S10 only: the story the writer's write is about (P4 run 2, Clearance Q1). */
    private ?string $writerStoryId = null;

    /** Inside setter S10: the one project an accept may create, once created. */
    private ?string $writerProjectId = null;

    /** The tables a writer's write may touch inside setter S10 (tenancy.md S10). */
    public const WRITER_TABLES = ['offers', 'offer_messages', 'story_access_requests', 'projects', 'project_members', 'company_activity'];

    /** The role inside setter S10: no internal check accepts it (P4 run 2). */
    public const WRITER = 'writer';

    /** The role inside setter S7: no internal check accepts it (C1). */
    public const PARTNER = 'partner';

    /** The role inside setter S8: no person, no membership; no check accepts it (P2-04). */
    public const PUBLIC = 'public';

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

    /** Inside setters S8 and S9: writes are refused (CompanyBuilder). */
    public function readOnly(): bool
    {
        return $this->publicRead || $this->feedRead;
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
        if ($this->writerStoryId !== null) {
            throw new LogicException('runAs is refused inside asWriter (setter S10).');
        }
        if ($this->partnerGrant !== null) {
            throw new LogicException('runAs is refused inside asPartner (setter S7).');
        }
        if ($this->publicRead) {
            throw new LogicException('runAs is refused inside asPublicReader (setter S8).');
        }
        if ($this->feedRead) {
            throw new LogicException('runAs is refused inside asFeedReader (setter S9).');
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
        if ($this->partnerGrant !== null || $this->writerStoryId !== null) {
            throw new LogicException('asPartner cannot be nested, or entered inside asWriter (setter S7).');
        }
        if ($this->publicRead || $this->feedRead) {
            throw new LogicException('asPartner is refused inside asPublicReader (setter S8) and asFeedReader (setter S9).');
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

    /**
     * Setter S8 (PublicPages only, P2-04, DA-T4): one public page read in the company that owns the
     * share link or showcase found by its token (X6a). No person and no membership; role 'public';
     * every write is refused while it is set. Refused inside S7 and inside itself; nothing nests in it.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function asPublicReader(string $companyId, Closure $callback): mixed
    {
        if ($this->publicRead || $this->feedRead || $this->partnerGrant !== null || $this->writerStoryId !== null) {
            throw new LogicException('asPublicReader cannot be nested or entered inside asPartner or asFeedReader (setter S8).');
        }
        $previous = [$this->companyId, $this->membershipId, $this->role, $this->userId];
        $this->companyId = self::uuid($companyId);
        $this->membershipId = null;
        $this->role = self::PUBLIC;
        $this->userId = null;
        $this->publicRead = true;

        try {
            return $callback();
        } finally {
            [$this->companyId, $this->membershipId, $this->role, $this->userId] = $previous;
            $this->publicRead = false;
        }
    }

    /**
     * Setter S9 (CalendarFeeds only, CH-010 T6): one calendar feed read in the company and as the
     * person that X12 found for the token, with the role their active membership has now (owner,
     * admin or member; anything else is refused). The app's own visibility rules apply unchanged.
     * Every write is refused while it is set. Refused inside S7, S8 and itself; nothing nests in it.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function asFeedReader(string $companyId, string $userId, string $role, Closure $callback): mixed
    {
        if ($this->feedRead || $this->publicRead || $this->partnerGrant !== null || $this->writerStoryId !== null) {
            throw new LogicException('asFeedReader cannot be nested or entered inside asPartner or asPublicReader (setter S9).');
        }
        if (! in_array($role, ['owner', 'admin', 'member'], true) || ! Str::isUuid($userId)) {
            throw new CompanyMismatch('asFeedReader is for an owner, admin or member only.');
        }
        $previous = [$this->companyId, $this->membershipId, $this->role, $this->userId];
        $this->companyId = self::uuid($companyId);
        $this->membershipId = null;
        $this->role = $role;
        $this->userId = strtolower($userId);
        $this->feedRead = true;

        try {
            return $callback();
        } finally {
            [$this->companyId, $this->membershipId, $this->role, $this->userId] = $previous;
            $this->feedRead = false;
        }
    }

    /**
     * Setter S10 (WriterWrite only, P4 run 2, Clearance Q1): one writer write into the company of the
     * offer or request it is about, after that row was re-read `FOR UPDATE` inside the write's
     * transaction with its story's writer the caller. Role 'writer' (no internal check accepts it),
     * the writer's user id, no membership. Every company-owned write inside it is checked by
     * guardWriterWrite(): only the tables of WRITER_TABLES, only rows of this one story, at most one
     * project. Must start with no current company (the writer's routes have none); nothing nests in it.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function asWriter(string $companyId, string $userId, string $storyId, Closure $callback): mixed
    {
        if ($this->writerStoryId !== null || $this->partnerGrant !== null || $this->publicRead || $this->feedRead) {
            throw new LogicException('asWriter cannot be nested or entered inside another setter (setter S10).');
        }
        if ($this->companyId !== null || ! Str::isUuid($userId) || ! Str::isUuid($storyId)) {
            throw new CompanyMismatch('asWriter starts with no current company, for a writer and a story.');
        }
        $this->companyId = self::uuid($companyId);
        $this->membershipId = null;
        $this->role = self::WRITER;
        $this->userId = strtolower($userId);
        $this->writerStoryId = strtolower($storyId);

        try {
            return $callback();
        } finally {
            $this->companyId = null;
            $this->role = null;
            $this->userId = null;
            $this->writerStoryId = null;
            $this->writerProjectId = null;
        }
    }

    /** Inside setter S10: the story the write is about; null everywhere else. */
    public function writerStoryId(): ?string
    {
        return $this->writerStoryId;
    }

    /**
     * Setter S10's guard, called for every company-owned write (BelongsToCompany for a model write,
     * CompanyBuilder for a bulk write). Outside S10 it does nothing. Inside it: the table must be one
     * of WRITER_TABLES; a model's row must be of the setter's story (`story_id`, or for a message its
     * offer's story, checked by the caller through `$storyOfRow`); one project at most, carrying the
     * story; its people only on that project.
     *
     * @param  array<string, mixed>|null  $row  a model's attributes; null for a bulk write
     */
    public function guardWriterWrite(string $table, ?array $row, ?string $storyOfRow = null): void
    {
        if ($this->writerStoryId === null) {
            return;
        }
        if (! in_array($table, self::WRITER_TABLES, true)) {
            throw new CompanyMismatch("A writer's write may not touch {$table} (setter S10).");
        }
        if ($row === null) {
            return;
        }
        $story = match ($table) {
            'offers', 'story_access_requests', 'projects' => $row['story_id'] ?? null,
            'offer_messages' => $storyOfRow,
            default => $this->writerStoryId,
        };
        if (! is_string($story) || strtolower($story) !== $this->writerStoryId) {
            throw new CompanyMismatch("A writer's write may touch only rows of its own story (setter S10).");
        }
        if ($table === 'projects') {
            $id = $row['id'] ?? null;
            if ($this->writerProjectId !== null && $id !== $this->writerProjectId) {
                throw new CompanyMismatch('An accept creates one project (setter S10).');
            }
            $this->writerProjectId = is_string($id) ? $id : null;
        }
        if ($table === 'project_members' && ($this->writerProjectId === null || ($row['project_id'] ?? null) !== $this->writerProjectId)) {
            throw new CompanyMismatch("A writer's write may add people only to the project it created (setter S10).");
        }
    }

    public function clear(): void
    {
        $this->writerStoryId = null;
        $this->writerProjectId = null;
        $this->publicRead = false;
        $this->feedRead = false;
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

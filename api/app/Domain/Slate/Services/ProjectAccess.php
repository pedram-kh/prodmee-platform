<?php

namespace App\Domain\Slate\Services;

use App\Domain\Slate\Models\Project;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which of the current company's projects a person sees (P2-01, D3; P2-02, D2–D5). The one rule:
 * every route, every Sícala tool and the context resolve projects through visible().
 *
 * - Owners and admins see every project of the company.
 * - Members and externals see the projects they are on (OnProject: put on it themselves, or, for a
 *   member, through a live group of theirs on the project; CH-008, G3).
 * - An external sees a project read-only, without notes, budget, origin or comments (audience()).
 *
 * The role and the person come from the verified membership (CurrentCompany, set by the `company`
 * middleware or by a stream re-entering it), never from the request. A person's rows give nothing
 * while they cannot enter the company (left, disabled): the company door refuses them (C6).
 */
final class ProjectAccess
{
    public const INTERNAL = 'internal';

    public const EXTERNAL = 'external';

    /** P2-02 half 2 (D11): a co-producing company's audiences, only ever from a grant, never from a role. */
    public const PARTNER_READ = 'partner_read';

    public const PARTNER_EDIT = 'partner_edit';

    /**
     * P2-04 (QA5, D-A3): a client on a public share or showcase page. Never a person's audience; only
     * PublicPages names it. Documents: Pitch deck and Files only.
     */
    public const CLIENT = 'client';

    private const INTERNAL_ROLES = ['owner', 'admin', 'member'];

    private const MANAGERS = ['owner', 'admin'];

    public function __construct(private readonly CurrentCompany $current, private readonly OnProject $onProject = new OnProject) {}

    /**
     * Limit a project query to what the current person may see (archived projects included only
     * if the query asks for them).
     *
     * @template TBuilder of Builder<Project>
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public function visible(Builder $query): Builder
    {
        // Setter S7 (C1): bound to the granted project; nothing else of the owner company.
        if (($grant = $this->current->partnerGrant()) !== null) {
            $query->where('projects.id', $grant->projectId);

            return $query;
        }
        if ($this->manages()) {
            return $query;
        }
        $userId = $this->current->userId();
        if ($userId === null || ! in_array($this->current->role(), ['member', 'external'], true)) {
            $query->whereRaw('false');

            return $query;
        }
        OnProject::where($query, $userId);

        return $query;
    }

    /** Whether the current person sees this project (the same rule as visible(), for one project). */
    public function sees(Project $project): bool
    {
        if ($project->company_id !== $this->current->id()) {
            return false;
        }
        if (($grant = $this->current->partnerGrant()) !== null) {
            return $project->id === $grant->projectId;
        }
        if ($this->manages()) {
            return true;
        }
        $userId = $this->current->userId();

        return $userId !== null
            && in_array($this->current->role(), ['member', 'external'], true)
            && $this->onProject->is($project, $userId);
    }

    /**
     * How the current person sees a project they can see: `internal` (owner, admin, a member on it)
     * or `external` (an external on it: read-only, no notes, budget, origin or comments; D5).
     * A shared project (half 2) is `partner_read` or `partner_edit`, **from its grant only**: the
     * grant PartnerAccess put on the project, or the one setter S7 runs under.
     *
     * Fails closed (P2-02 review R1): only owner, admin and member are internal. Any other or
     * missing role, `partner` included, gets the most restrictive audience.
     *
     * @return 'internal'|'external'|'partner_read'|'partner_edit'
     */
    public function audience(?Project $project = null): string
    {
        $grant = $this->current->partnerGrant() ?? $project?->partnerGrant;
        if ($grant !== null && ($project === null || $project->id === $grant->projectId)) {
            return $grant->edits() ? self::PARTNER_EDIT : self::PARTNER_READ;
        }

        return in_array($this->current->role(), self::INTERNAL_ROLES, true) ? self::INTERNAL : self::EXTERNAL;
    }

    /** Internal notes and origin: the project's own company only (D5, D11). */
    public static function seesNotes(string $audience): bool
    {
        return $audience === self::INTERNAL;
    }

    /** Budget tier: the company and its partners, never externals (D5, D11). */
    public static function seesBudget(string $audience): bool
    {
        return in_array($audience, [self::INTERNAL, self::PARTNER_READ, self::PARTNER_EDIT], true);
    }

    /**
     * CH-009 F11f: the production type: the company and its partners (internal people and partners,
     * Pedram's ruling); never an external, never a client (a public page never carries it).
     */
    public static function seesProductionType(string $audience): bool
    {
        return in_array($audience, [self::INTERNAL, self::PARTNER_READ, self::PARTNER_EDIT], true);
    }

    /**
     * Money (P2-05, D-B1, DB-10): the budget plan and pre-production costs. The company and its
     * partners (a partner reads the plan, QB2 = B); never an external, never a client.
     */
    public static function seesMoney(string $audience): bool
    {
        return self::seesBudget($audience);
    }

    /** The talent shortlist (P2-05, QB1 = B): the company and its partners, never an external. */
    public static function seesShortlist(string $audience): bool
    {
        return in_array($audience, [self::INTERNAL, self::PARTNER_READ, self::PARTNER_EDIT], true);
    }

    /** The distribution list and notify (P2-05, DB-7 = A): the owner company only. */
    public static function seesDistribution(string $audience): bool
    {
        return $audience === self::INTERNAL;
    }

    /** Videos and viewing links of post and delivery (P2-05, QB8 = B): the company and its partners. */
    public static function seesVideo(string $audience): bool
    {
        return in_array($audience, [self::INTERNAL, self::PARTNER_READ, self::PARTNER_EDIT], true);
    }

    /** Comments: the company and partners with edit (D11). */
    public static function seesComments(string $audience): bool
    {
        return in_array($audience, [self::INTERNAL, self::PARTNER_EDIT], true);
    }

    /**
     * The document collections each audience may see (P2-05 walk, review R1): an allowlist per
     * audience. An audience not listed here, or a collection not listed for it, sees nothing, so a
     * new collection stays hidden from everyone until it is added below.
     *
     * - internal and both partners: every collection of P2-03 and P2-05 (D6, D11).
     * - external: not budget documents, pre-production contracts (QB3 = B), post or delivery (QB8 = B).
     * - client (P2-04, QA5): Pitch deck and Files only.
     * - greenlight (P3, P6 = A): the internal audience only; a partner, an external or a client never.
     */
    private const DOCUMENT_COLLECTIONS = [
        self::INTERNAL => ['pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery', 'greenlight'],
        self::PARTNER_READ => ['pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery'],
        self::PARTNER_EDIT => ['pitch_deck', 'scripts', 'bible', 'budget', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts', 'dailies', 'shooting_plans', 'post', 'delivery'],
        self::EXTERNAL => ['pitch_deck', 'scripts', 'bible', 'general', 'prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'dailies', 'shooting_plans'],
        self::CLIENT => ['pitch_deck', 'general'],
    ];

    /** Documents (P2-03, D6; P2-05 D-B1, walk R1): fails closed, see DOCUMENT_COLLECTIONS. */
    public static function seesDocuments(string $audience, string $collection): bool
    {
        return in_array($collection, self::DOCUMENT_COLLECTIONS[$audience] ?? [], true);
    }

    /**
     * The collections an audience may see in one section of the project page (D6; P2-05 sections),
     * in their order on the page.
     *
     * @return list<string>
     */
    public static function documentCollections(string $audience, string $section = 'documents'): array
    {
        /** @var array<string, list<string>> $sections */
        $sections = config('prodmee.slate.documents.sections');

        return array_values(array_filter($sections[$section] ?? [], fn (string $c) => self::seesDocuments($audience, $c)));
    }

    /** Owners, admins and members (not externals): create projects and read the company's formats and genres. */
    public function internal(): bool
    {
        return in_array($this->current->role(), self::INTERNAL_ROLES, true);
    }

    /** Owners and admins see every project, archive and restore, manage people, formats and genres, and delete anyone's comment. */
    public function manages(): bool
    {
        return in_array($this->current->role(), self::MANAGERS, true);
    }

    /** A project the person may see, by id (archived included), or null. */
    public function find(string $id): ?Project
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }

        return $this->visible(Project::query()->withTrashed())->whereKey($id)->first();
    }
}

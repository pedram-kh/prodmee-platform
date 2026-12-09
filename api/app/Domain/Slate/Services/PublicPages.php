<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\Files;
use App\Domain\Platform\Services\LegacyIds;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Models\Showcase;
use App\Domain\Slate\Models\ShowcaseProject;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CompanyScope;
use App\Support\Tenancy\CurrentCompany;
use Closure;

/**
 * Public share and showcase pages (P2-04; tenancy.md X6a, X6b and setter S8). The only file that
 * reads a link or showcase by its token across companies (X6a) and the only caller of setter S8:
 * the page is read inside the owner company, read-only, with no person. An unknown, malformed,
 * revoked, expired or deleted token, or a suspended company, gives null (the same "no longer
 * available" for all, D-A4).
 */
final class PublicPages
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly Companies $companies,
        private readonly ProjectDocuments $documents,
        private readonly ProjectCover $cover,
        private readonly Files $files,
        private readonly LegacyIds $legacy,
    ) {}

    /**
     * The project behind a share token as the client sees it, or null (D-A4). A shown page counts one
     * view on the link (QA8: the count and the time only), written after S8 has ended.
     */
    public function share(string $token): ?PublicProject
    {
        $link = $this->shareLink($token);
        if ($link === null) {
            return null;
        }
        $page = $this->within($link->company_id, fn () => $this->project($link->company_id, $link->project_id, $link->share_documents));
        if ($page !== null) {
            ProjectShareLink::query()->withoutGlobalScope(CompanyScope::class)->whereKey($link->id)
                ->increment('view_count', 1, ['last_viewed_at' => now()]);
        }

        return $page;
    }

    /**
     * The live projects of a showcase as the client sees them (cards: no documents), or null when
     * the showcase is unavailable or has no live project (D-A4, QA10). A shown page counts one view.
     */
    public function showcasePage(string $token): ?PublicShowcase
    {
        $showcase = $this->showcase($token);
        if ($showcase === null) {
            return null;
        }
        $page = $this->within($showcase->company_id, function () use ($showcase): ?PublicShowcase {
            $company = $this->companies->branding($showcase->company_id);
            $projects = [];
            foreach ($this->showcaseProjectIds($showcase) as $projectId) {
                $project = $this->project($showcase->company_id, $projectId, false);
                if ($project !== null) {
                    $projects[] = $project;
                }
            }

            return $company === null || $projects === [] ? null : new PublicShowcase($showcase->title, $showcase->note, $projects, $company);
        });
        if ($page !== null) {
            Showcase::query()->withoutGlobalScope(CompanyScope::class)->whereKey($showcase->id)
                ->increment('view_count', 1, ['last_viewed_at' => now()]);
        }

        return $page;
    }

    /**
     * One live project of a showcase, with its documents when the showcase shares them; not a view.
     * M5 (LEGACY-01, ruling Q13): an old link names the project by the old platform's integer id;
     * it is looked up in the showcase's own company (legacy_id_map, inside S8) and then checked like
     * any id. An unknown id, or a project the showcase does not hold, is the same miss as always.
     */
    public function showcaseProject(string $token, string $projectId): ?PublicProject
    {
        $showcase = $this->showcase($token);
        if ($showcase === null) {
            return null;
        }

        return $this->within($showcase->company_id, function () use ($showcase, $projectId): ?PublicProject {
            $id = preg_match('/^[1-9][0-9]{0,9}$/', $projectId) === 1 ? $this->legacy->newId('projects', $projectId) : $projectId;

            return $id !== null && in_array($id, $this->showcaseProjectIds($showcase), true)
                ? $this->project($showcase->company_id, $id, $showcase->share_documents)
                : null;
        });
    }

    /**
     * A 60-second URL for one document on a share or showcase page (D-A3), or null: the same rules
     * as the page (documents shared, Pitch deck and Files, no partner upload, the project live).
     */
    public function documentUrl(string $kind, string $token, string $documentId, bool $download): ?string
    {
        $owner = $kind === 'showcase' ? $this->showcase($token) : $this->shareLink($token);
        if ($owner === null || ! $owner->share_documents) {
            return null;
        }

        return $this->within($owner->company_id, function () use ($owner, $documentId, $download): ?string {
            $projectIds = $owner instanceof Showcase ? $this->showcaseProjectIds($owner) : [$owner->project_id];
            foreach ($projectIds as $projectId) {
                $page = $this->project($owner->company_id, $projectId, true);
                foreach ($page === null ? [] : $page->documents as $d) {
                    if ($d['document']->id === $documentId && $d['file']->ready()) {
                        return $this->files->documentUrl($d['file'], $download);
                    }
                }
            }

            return null;
        });
    }

    /**
     * X6b: a showcase's project ids in order (inside S8).
     *
     * @return list<string>
     */
    private function showcaseProjectIds(Showcase $showcase): array
    {
        /** @var list<string> $ids */
        $ids = ShowcaseProject::query()->where('showcase_id', $showcase->id)->orderBy('position')->orderBy('id')->pluck('project_id')->all();

        return $ids;
    }

    /**
     * X6b, inside S8: one live project of the owner company with what a client may see. Documents:
     * Pitch deck and Files (the client audience), never a partner's upload, only when shared.
     */
    private function project(string $companyId, string $projectId, bool $shareDocuments): ?PublicProject
    {
        $project = Project::query()->with(['formatOption', 'genreOption'])->whereKey($projectId)->first();
        $company = $this->companies->branding($companyId);
        if ($project === null || $company === null) {
            return null;
        }
        $documents = ! $shareDocuments ? [] : array_values(array_filter(
            $this->documents->of($project, ProjectAccess::CLIENT),
            fn (array $d) => $d['document']->added_as_company_id === null && $d['file']->ready(),
        ));

        return new PublicProject($project, $this->cover->urls($project), $documents, $company);
    }

    /** X6a: a live share link by its token, in an active company. */
    public function shareLink(string $token): ?ProjectShareLink
    {
        if (! ShareTokens::valid(ShareTokens::SHARE, $token)) {
            return null;
        }
        $link = ProjectShareLink::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('token_hash', ShareTokens::hash($token))
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        return $link !== null && $this->companies->isActive($link->company_id) ? $link : null;
    }

    /** X6a: a live showcase by its token, in an active company. */
    public function showcase(string $token): ?Showcase
    {
        if (! ShareTokens::valid(ShareTokens::SHOWCASE, $token)) {
            return null;
        }
        $showcase = Showcase::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('token_hash', ShareTokens::hash($token))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        return $showcase !== null && $this->companies->isActive($showcase->company_id) ? $showcase : null;
    }

    /**
     * Setter S8: run one public page read inside the owner company, read-only (X6b).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $read
     * @return TReturn
     */
    public function within(string $companyId, Closure $read): mixed
    {
        return $this->current->asPublicReader($companyId, $read);
    }
}

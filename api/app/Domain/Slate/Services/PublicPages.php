<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Actions\ProjectCover;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Slate\Models\Showcase;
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

    /** A 60-second URL for one document on a share page (D-A3), or null: the same rules as the page. */
    public function shareDocumentUrl(string $token, string $documentId, bool $download): ?string
    {
        $link = $this->shareLink($token);
        if ($link === null || ! $link->share_documents) {
            return null;
        }

        return $this->within($link->company_id, function () use ($link, $documentId, $download): ?string {
            $page = $this->project($link->company_id, $link->project_id, true);
            foreach ($page === null ? [] : $page->documents as $d) {
                if ($d['document']->id === $documentId && $d['file']->ready()) {
                    return $this->files->documentUrl($d['file'], $download);
                }
            }

            return null;
        });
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

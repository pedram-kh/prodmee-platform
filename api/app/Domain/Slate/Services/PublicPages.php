<?php

namespace App\Domain\Slate\Services;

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
    ) {}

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

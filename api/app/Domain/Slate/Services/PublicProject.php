<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\ImageUrls;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;

/**
 * One project as a client sees it (P2-04, X6b), read inside setter S8. PublicProjectResource picks
 * the fields shown (D-A1); `documents` is empty unless the link or showcase shares documents.
 */
final readonly class PublicProject
{
    /**
     * @param  list<array{document: ProjectDocument, file: DocumentFacts}>  $documents
     * @param  array{name: string, logo: array{sm: string, lg: string}|null}  $company
     */
    public function __construct(
        public Project $project,
        public ?ImageUrls $cover,
        public array $documents,
        public array $company,
    ) {}
}

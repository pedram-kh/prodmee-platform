<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;

/**
 * Reading a project's documents (P2-03, D6). Only the collections the person's audience may see;
 * live links only; ordered by collection (the page's order) then position. For a shared project the
 * links are the owner's rows through PartnerAccess::rows and the files through Files::documentsIn
 * (tenancy.md X5b), never through the current company's scope.
 */
final class ProjectDocuments
{
    public const FILES = 'project_document';

    public function __construct(
        private readonly ProjectAccess $access,
        private readonly PartnerAccess $partners,
        private readonly Files $files,
    ) {}

    /**
     * The documents of a project the person may see, with their files' facts (a rejected or missing
     * file is left out).
     *
     * `$audience` is given by a job that runs with no role (auto-fill, internal people only, C3);
     * otherwise it is the current person's.
     *
     * @return list<array{document: ProjectDocument, file: DocumentFacts}>
     */
    public function of(Project $project, ?string $audience = null): array
    {
        $collections = ProjectAccess::documentCollections($audience ?? $this->access->audience($project));
        /** @var list<ProjectDocument> $rows */
        $rows = $this->partners->rows($project, ProjectDocument::class)
            ->whereIn('project_documents.collection', $collections)
            ->orderBy('project_documents.position')->orderBy('project_documents.id')
            ->get()->all();
        $facts = $this->facts($project, array_map(fn (ProjectDocument $d) => $d->file_id, $rows));

        $list = [];
        foreach ($collections as $collection) {
            foreach ($rows as $row) {
                $file = $facts[$row->file_id] ?? null;
                if ($row->collection === $collection && $file !== null && in_array($file->status, ['ready', 'processing'], true)) {
                    $list[] = ['document' => $row, 'file' => $file];
                }
            }
        }

        return $list;
    }

    /**
     * One document of the project the person may see, or null (another project, a hidden collection,
     * removed, or its file not live).
     *
     * @return array{document: ProjectDocument, file: DocumentFacts}|null
     */
    public function find(Project $project, string $documentId): ?array
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $documentId) !== 1) {
            return null;
        }
        $row = $this->partners->rows($project, ProjectDocument::class)->whereKey($documentId)->first();
        if (! $row instanceof ProjectDocument || ! ProjectAccess::seesDocuments($this->access->audience($project), $row->collection)) {
            return null;
        }
        $file = $this->facts($project, [$row->file_id])[$row->file_id] ?? null;

        return $file === null || ! in_array($file->status, ['ready', 'processing'], true) ? null : ['document' => $row, 'file' => $file];
    }

    /** Live links in one collection (the per-collection limit, D3). */
    public function count(Project $project, string $collection): int
    {
        return $this->partners->rows($project, ProjectDocument::class)->where('project_documents.collection', $collection)->count();
    }

    /**
     * @param  list<string>  $fileIds
     * @return array<string, DocumentFacts>
     */
    private function facts(Project $project, array $fileIds): array
    {
        return $project->partnerGrant === null
            ? $this->files->documents(self::FILES, $fileIds)
            : $this->partners->documentFiles($project, self::FILES, $fileIds);
    }
}

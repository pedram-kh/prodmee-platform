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
     * otherwise it is the current person's. `$section` (P2-05): the page section's collections.
     *
     * @return list<array{document: ProjectDocument, file: DocumentFacts}>
     */
    public function of(Project $project, ?string $audience = null, string $section = 'documents'): array
    {
        $collections = ProjectAccess::documentCollections($audience ?? $this->access->audience($project), $section);
        /** @var list<ProjectDocument> $rows */
        $rows = $this->partners->rows($project, ProjectDocument::class)
            ->whereIn('project_documents.collection', $collections)
            ->orderBy('project_documents.position')->orderBy('project_documents.id')
            ->get()->all();
        $facts = $this->facts($project, array_map(fn (ProjectDocument $d) => $d->file_id, $rows));

        // P2-05 (DB-4): production's dated collections newest first; the others by position.
        $dated = (array) config('prodmee.slate.documents.dated');
        $newest = $rows;
        usort($newest, fn (ProjectDocument $a, ProjectDocument $b) => [$b->created_at->getTimestamp(), $b->id] <=> [$a->created_at->getTimestamp(), $a->id]);
        $list = [];
        foreach ($collections as $collection) {
            foreach (in_array($collection, $dated, true) ? $newest : $rows as $row) {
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

    /**
     * Documents Sícala may read for the current person (P2-03 D11, D6): the project as they see it
     * (their own company's, or shared with it, X5a), and of the given ids only those in a collection
     * their audience sees, in the order given. Null when the project is not theirs to see.
     *
     * @param  list<string>  $documentIds
     * @return list<array{id: string, title: string, file: DocumentFacts}>|null
     */
    public function readable(string $projectId, array $documentIds): ?array
    {
        $project = $this->access->find($projectId) ?? $this->partners->find($projectId);
        if ($project === null) {
            return null;
        }
        $list = [];
        foreach ($documentIds as $id) {
            $found = $this->find($project, $id);
            if ($found !== null) {
                $list[] = ['id' => $found['document']->id, 'title' => $found['document']->label ?? $found['file']->originalName ?? 'document', 'file' => $found['file'], 'collection' => $found['document']->collection];
            }
        }

        return $list;
    }

    /**
     * The current shooting plan of a list from of() (P2-05, DB-4): the pinned one, else the newest.
     *
     * @param  list<array{document: ProjectDocument, file: DocumentFacts}>  $list
     */
    public static function currentPlan(array $list): ?string
    {
        $plans = array_values(array_filter($list, fn (array $i) => $i['document']->collection === 'shooting_plans'));
        foreach ($plans as $i) {
            if ($i['document']->pinned_at !== null) {
                return $i['document']->id;
            }
        }

        return $plans[0]['document']->id ?? null;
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

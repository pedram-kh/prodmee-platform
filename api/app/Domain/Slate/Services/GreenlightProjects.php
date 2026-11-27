<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Http\Resources\ChoiceShape;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectDocument;
use App\Domain\Slate\Models\ProjectMember;
use App\Support\Tenancy\CurrentCompany;

/**
 * What the Greenlight domain may read about projects (STANDARDS §5.1; P3), inside the current company
 * only: never through a partner grant, so a co-producing company never reaches the owner's pipeline
 * (P4 = A). The greenlight decides who sees a pipeline (GreenlightAccess); this service answers the
 * project's side of it and returns only the fields a pipeline shows (C1): title, format, genre, and the
 * logline and tagline the intake form is pre-filled from.
 */
final class GreenlightProjects
{
    public const COLLECTION = 'greenlight';

    public function __construct(
        private readonly ProjectAccess $access,
        private readonly CurrentCompany $current,
        private readonly Files $files,
        private readonly SlateLists $lists,
    ) {}

    /** A project of the current company by id (archived included), with the pipeline's fields; null otherwise. */
    public function facts(string $id): ?GreenlightProjectFacts
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $id) !== 1 || $this->current->partnerGrant() !== null) {
            return null;
        }
        $project = Project::query()->withTrashed()->with(['formatOption', 'genreOption'])->whereKey($id)->first();

        return $project instanceof Project ? $this->of($project) : null;
    }

    /**
     * Facts for several projects of the current company (the Greenlight page).
     *
     * @param  list<string>  $ids
     * @return array<string, GreenlightProjectFacts>
     */
    public function factsMany(array $ids): array
    {
        if ($ids === [] || $this->current->partnerGrant() !== null) {
            return [];
        }
        $list = [];
        foreach (Project::query()->withTrashed()->with(['formatOption', 'genreOption'])->whereIn('id', $ids)->get() as $project) {
            $list[$project->id] = $this->of($project);
        }

        return $list;
    }

    /**
     * Whether the current person sees this project as one of its own company's people (owner, admin,
     * or a member on it): the people who run its pipeline. An external, a partner and anyone else: no.
     */
    public function insider(string $id): bool
    {
        if ($this->current->partnerGrant() !== null || ! $this->access->internal()) {
            return false;
        }
        $project = $this->access->find($id);

        return $project !== null && $this->access->audience($project) === ProjectAccess::INTERNAL;
    }

    /**
     * Of these projects, the ones the current person sees as an insider (the Greenlight page).
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function insiderIds(array $ids): array
    {
        if ($ids === [] || $this->current->partnerGrant() !== null || ! $this->access->internal()) {
            return [];
        }
        /** @var list<string> $found */
        $found = $this->access->visible(Project::query()->withTrashed())->whereIn('id', $ids)->pluck('id')->all();

        return $found;
    }

    /**
     * The people put on a project (ids): who hears about its pipeline's decisions.
     *
     * @return list<string>
     */
    public function peopleIds(string $id): array
    {
        /** @var list<string> $ids */
        $ids = ProjectMember::query()->where('project_id', $id)->orderBy('created_at')->pluck('user_id')->all();

        return $ids;
    }

    /**
     * A live document of the `greenlight` collection on this project, with its file's facts; null for
     * any other collection, another project, a removed link or a file that is not live.
     *
     * @return array{id: string, file: DocumentFacts}|null
     */
    public function document(string $projectId, string $documentId): ?array
    {
        return $this->documents($projectId, [$documentId])[$documentId] ?? null;
    }

    /** The live `greenlight` document of this project made from this upload (its file), or null. */
    public function documentOfUpload(string $projectId, string $fileId): ?string
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $fileId) !== 1 || $this->current->partnerGrant() !== null) {
            return null;
        }
        $id = ProjectDocument::query()->where('project_id', $projectId)->where('collection', self::COLLECTION)->where('file_id', $fileId)->value('id');

        return is_string($id) && $this->document($projectId, $id) !== null ? $id : null;
    }

    /**
     * @param  list<string>  $documentIds
     * @return array<string, array{id: string, file: DocumentFacts}> document id => its facts
     */
    public function documents(string $projectId, array $documentIds): array
    {
        $documentIds = array_values(array_filter($documentIds, fn (string $d) => preg_match('/^[0-9a-f-]{36}$/i', $d) === 1));
        if ($documentIds === [] || $this->current->partnerGrant() !== null) {
            return [];
        }
        $rows = ProjectDocument::query()->where('project_id', $projectId)->where('collection', self::COLLECTION)
            ->whereIn('id', $documentIds)->get(['id', 'file_id']);
        $facts = $this->files->documents(ProjectDocuments::FILES, array_values(array_map(fn (ProjectDocument $d) => $d->file_id, $rows->all())));
        $list = [];
        foreach ($rows as $row) {
            $file = $facts[$row->file_id] ?? null;
            if ($file !== null && in_array($file->status, ['ready', 'processing'], true)) {
                $list[$row->id] = ['id' => $row->id, 'file' => $file];
            }
        }

        return $list;
    }

    private function of(Project $project): GreenlightProjectFacts
    {
        return new GreenlightProjectFacts(
            $project->id,
            $project->title,
            ChoiceShape::of($project->format, $project->formatOption),
            ChoiceShape::of($project->genre, $project->genreOption),
            $project->genreOption->name ?? ($project->genre === null ? null : $this->lists->label('genre', $project->genre, app()->getLocale())),
            $project->logline,
            $project->tagline,
            $project->trashed(),
        );
    }
}

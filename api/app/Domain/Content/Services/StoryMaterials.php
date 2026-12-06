<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Actions\ManageStoryDocuments;
use App\Domain\Content\Enums\MaterialVisibility;
use App\Domain\Content\Exceptions\MaterialLocked;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tenancy X13 (P4): a story's materials as a producer's internal person sees them. Pinned to the
 * story of the route (already found published by Discover). Every material is listed by its name,
 * kind and lock; a file row of the writer's (`user_files`) is read **only** for a material that may
 * be opened: public (run 1), or (run 2) granted to the current company, or under its accepted deal,
 * checked on **every** request. A link lives 60 seconds (a video's playback 15 minutes, asked again).
 */
final class StoryMaterials
{
    public function __construct(private readonly Files $files) {}

    /**
     * @return list<array{document: StoryDocument, file: DocumentFacts|null, unlocked: bool}>
     *                                                                                        the materials in order; `file` only when unlocked and the file exists
     */
    public function forProducer(Story $story, string $companyId): array
    {
        $documents = StoryDocument::query()->where('story_id', $story->id)->orderBy('position')->orderBy('created_at')->get();
        $unlocked = [];
        foreach ($documents as $d) {
            if ($this->mayOpen($story, $d, $companyId)) {
                $unlocked[] = $d->file_id;
            }
        }
        $files = $this->files->userDocuments($story->writer->user_id, ManageStoryDocuments::FILES, $unlocked);

        $list = [];
        foreach ($documents as $document) {
            $open = in_array($document->file_id, $unlocked, true);
            $file = $open ? ($files[$document->file_id] ?? null) : null;
            // A material still being processed or refused is not shown to producers.
            if ($open && ($file === null || ! $file->ready())) {
                continue;
            }
            $list[] = ['document' => $document, 'file' => $file, 'unlocked' => $open];
        }

        return $list;
    }

    /**
     * A link to open or download a material: only after the check, on every request.
     *
     * @return array{url: string, expiresAt: string, video: bool}
     */
    public function link(Story $story, string $documentId, string $companyId, bool $download): array
    {
        $document = StoryDocument::query()->where('story_id', $story->id)->whereKey($documentId)->first()
            ?? throw new NotFoundHttpException;
        if (! $this->mayOpen($story, $document, $companyId)) {
            throw new MaterialLocked;
        }
        $file = $this->files->userDocuments($story->writer->user_id, ManageStoryDocuments::FILES, [$document->file_id])[$document->file_id] ?? null;
        if ($file === null || ! $file->ready()) {
            throw new NotFoundHttpException;
        }

        return self::linkFor($this->files, $file, $download);
    }

    /**
     * @return array{url: string, expiresAt: string, video: bool}
     */
    public static function linkFor(Files $files, DocumentFacts $file, bool $download): array
    {
        if (str_starts_with($file->mimeType, 'video/') && ! $download) {
            return $files->videoUrl($file) + ['video' => true];
        }
        $ttl = config('prodmee.files.document_url_ttl_seconds');
        assert(is_int($ttl));

        return ['url' => $files->documentUrl($file, $download), 'expiresAt' => now()->addSeconds($ttl)->toIso8601ZuluString(), 'video' => false];
    }

    /**
     * Public, or (run 2) the company's grant or accepted deal. Run 1 has no grants: gated stays shut.
     */
    private function mayOpen(Story $story, StoryDocument $document, string $companyId): bool
    {
        return $document->visibility === MaterialVisibility::Public;
    }
}

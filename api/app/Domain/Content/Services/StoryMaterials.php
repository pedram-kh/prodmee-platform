<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Actions\ManageStoryDocuments;
use App\Domain\Content\Enums\AccessStatus;
use App\Domain\Content\Enums\MaterialVisibility;
use App\Domain\Content\Enums\OfferStatus;
use App\Domain\Content\Exceptions\MaterialLocked;
use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\StoryAccessRequest;
use App\Domain\Content\Models\StoryDocument;
use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\Files;
use App\Support\Tenancy\CurrentCompany;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tenancy X13 (P4): a story's materials as a producer's internal person sees them. Pinned to the
 * story of the route (already found published by Discover). Every material is listed by its name,
 * kind and lock; a file row of the writer's (`user_files`) is read **only** for a material that may
 * be opened: public (run 1), or (run 2) granted to the current company, or under its accepted deal,
 * checked on **every** request (companyAccess). A link lives 60 seconds (a video's playback 15 minutes, asked again).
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
        $access = self::companyAccess($story, $companyId);
        $unlocked = [];
        foreach ($documents as $d) {
            if ($access || $d->visibility === MaterialVisibility::Public) {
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
        if ($document->visibility !== MaterialVisibility::Public && ! self::companyAccess($story, $companyId)) {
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
     * Run 2 (Clearance Q4): the current company may open the gated materials while the writer has
     * granted its request or it holds an accepted offer on the story. Read in the current company
     * (scope C) on every call: a revoke or a decline closes them at once.
     */
    public static function companyAccess(Story $story, string $companyId): bool
    {
        if (app(CurrentCompany::class)->require() !== $companyId) {
            return false;
        }

        return StoryAccessRequest::query()->where('story_id', $story->id)->where('status', AccessStatus::Granted->value)->exists()
            || Offer::query()->where('story_id', $story->id)->where('status', OfferStatus::Accepted->value)->exists();
    }
}

<?php

namespace App\Domain\Platform\Services;

use App\Domain\Platform\Actions\ConfirmUpload;
use App\Domain\Platform\Actions\CopyDocument;
use App\Domain\Platform\Actions\FileRows;
use App\Domain\Platform\Actions\RequestUpload;
use App\Domain\Platform\Actions\VideoUpload;
use App\Domain\Platform\Documents\OfficeText;
use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Models\UserFile;
use App\Domain\Platform\Services\Exceptions\UploadNotFound;
use App\Domain\Platform\Storage\ObjectStore;
use App\Support\Tenancy\CompanyScope;
use Closure;

/**
 * Files, as other domains use them (STANDARDS §5.1). The caller has already authorized the action
 * with its own policy; a company collection works inside the current company only.
 *
 * P2-03 documents: facts about stored documents (never their URLs in lists), a download URL valid
 * 60 seconds with the checked type and a forced disposition (D5, P7 = A), and the bytes for AI.
 * `documentsIn` is the one read of another company's files (tenancy.md X5b), for PartnerAccess only.
 */
final class Files
{
    public function __construct(
        private readonly FileCollections $collections,
        private readonly RequestUpload $request,
        private readonly ConfirmUpload $confirm,
        private readonly ObjectStore $store,
        private readonly VideoUpload $video,
    ) {}

    public function collection(string $name): FileCollection
    {
        return $this->collections->get($name);
    }

    /**
     * @param  array<string, string>  $context  given back to the collection's ready handler (P2-03: a cover's project)
     */
    public function requestUpload(string $collection, string $type, int $bytes, string $actorId, ?string $originalName = null, array $context = []): UploadTicket
    {
        return ($this->request)($this->collections->get($collection), $type, $bytes, $actorId, $originalName, $context);
    }

    /** @return list<string> the video types uploaded in parts (P2-05, D-B6) */
    public function videoTypes(): array
    {
        return VideoUpload::types();
    }

    /** P2-05 (D-B6): start a video upload in parts (the rate limit and the quota first). */
    public function startVideoUpload(string $collection, string $type, int $bytes, string $actorId, ?string $originalName = null): VideoTicket
    {
        return $this->video->start($this->collections->get($collection), $type, $bytes, $actorId, $originalName);
    }

    /** @return list<array{partNumber: int, url: string}> */
    public function videoPartUrls(string $collection, string $uploadId, string $actorId, int $from, int $to): array
    {
        return $this->video->partUrls($this->collections->get($collection), $uploadId, $actorId, $from, $to);
    }

    /** @return list<array{partNumber: int, etag: string, size: int}> */
    public function videoParts(string $collection, string $uploadId, string $actorId): array
    {
        return $this->video->parts($this->collections->get($collection), $uploadId, $actorId);
    }

    /** @param  list<array{partNumber: int, etag: string}>  $parts */
    public function completeVideoUpload(string $collection, string $uploadId, string $actorId, array $parts): UploadState
    {
        return $this->state($this->video->complete($this->collections->get($collection), $uploadId, $actorId, $parts));
    }

    /**
     * A playable URL for a ready video the caller read for its audience (P2-05, QB8 = B, PQ3 = A):
     * inline, its type forced, valid `playback_ttl_seconds`; the page asks again when it expires, and
     * the access check runs again each time.
     *
     * @return array{url: string, expiresAt: string}
     */
    public function videoUrl(DocumentFacts $video): array
    {
        $ttl = config('prodmee.files.video.playback_ttl_seconds');
        assert(is_int($ttl));
        $now = now()->getTimestamp();

        return [
            'url' => $this->store->signedGet($video->key.'/original', $video->mimeType, 'inline', $now, $ttl),
            'expiresAt' => now()->addSeconds($ttl)->toIso8601ZuluString(),
        ];
    }

    public function confirmUpload(string $collection, string $uploadId, string $actorId): UploadState
    {
        return $this->state(($this->confirm)($this->collections->get($collection), $uploadId, $actorId));
    }

    /** An upload of the actor's own, for polling. */
    public function uploadState(string $collection, string $uploadId, string $actorId): UploadState
    {
        $file = FileRows::query($this->collections->get($collection))
            ->whereKey($uploadId)->where('collection', $collection)->where('uploaded_by', $actorId)->first();
        if (! $file instanceof UserFile && ! $file instanceof CompanyFile) {
            throw new UploadNotFound;
        }

        return $this->state($file);
    }

    /** The URLs of a ready image, or null (none, not ready, deleted or purged). */
    public function imageUrls(string $collection, ?string $fileId): ?ImageUrls
    {
        return $fileId === null ? null : ($this->imageUrlsMany($collection, [$fileId])[$fileId] ?? null);
    }

    /**
     * One query for many files (lists).
     *
     * @param  list<string>  $fileIds
     * @return array<string, ImageUrls>
     */
    public function imageUrlsMany(string $collection, array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }
        $files = FileRows::query($this->collections->get($collection))
            ->whereIn('id', array_values(array_unique($fileIds)))
            ->where('collection', $collection)
            ->where('status', FileStatus::Ready->value)
            ->whereNull('purged_at')
            ->get();

        $urls = [];
        foreach ($files as $file) {
            $urls[$file->id] = $this->urlsFor($file);
        }

        return $urls;
    }

    /**
     * URLs of a file its owner references only once it is ready (a company's logo_file_id), signed
     * from the key convention without reading the file row: lists that span companies (the
     * switcher, X10) never read company_files.
     */
    public function imageUrlsOfReadyFile(string $collection, string $ownerId, string $fileId): ImageUrls
    {
        return $this->urlsForKey(UserFile::baseKey($this->collections->get($collection)->owner, $ownerId, $fileId));
    }

    /**
     * P2-06 C-S5 (DC-4): a ready document copied into a new file of the current company in
     * $collection (verified and ready at once within a company; processed again across companies).
     * The new file's id.
     */
    public function copyDocument(DocumentFacts $source, string $collection, string $actorId): string
    {
        return app(CopyDocument::class)($source, $this->collections->get($collection), $actorId)->id;
    }

    /** Soft-deletes a file (STANDARDS §2.5); files:prune removes its objects later (C2). */
    public function remove(string $collection, string $fileId): void
    {
        FileRows::query($this->collections->get($collection))->whereKey($fileId)->where('collection', $collection)->first()?->delete();
    }

    /**
     * Facts about the current company's documents (company scope), any status.
     *
     * @param  list<string>  $fileIds
     * @return array<string, DocumentFacts>
     */
    public function documents(string $collection, array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }
        $rows = FileRows::query($this->collections->get($collection))
            ->whereIn('id', array_values(array_unique($fileIds)))->where('collection', $collection)->whereNull('purged_at')->get();

        return $this->facts($rows->all());
    }

    /**
     * P4: facts about a person's own documents in a user collection (a writer's story materials), any
     * status, pinned to that person. Content calls it for the writer's own story, and (tenancy X13)
     * for a producer only after StoryMaterials checked the material may be opened.
     *
     * @param  list<string>  $fileIds
     * @return array<string, DocumentFacts>
     */
    public function userDocuments(string $userId, string $collection, array $fileIds): array
    {
        if ($fileIds === [] || $this->collections->get($collection)->ownedByCompany()) {
            return [];
        }
        $rows = UserFile::query()->where('user_id', $userId)->whereIn('id', array_values(array_unique($fileIds)))
            ->where('collection', $collection)->whereNull('purged_at')->get();

        return $this->facts($rows->all());
    }

    /**
     * X5b (tenancy.md): facts about another company's documents, for a shared project only. Called by
     * Slate's PartnerAccess after it read the grant and the project's links; pinned to that company.
     *
     * @param  list<string>  $fileIds
     * @return array<string, DocumentFacts>
     */
    public function documentsIn(string $companyId, string $collection, array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }
        $rows = CompanyFile::query()->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)->whereIn('id', array_values(array_unique($fileIds)))
            ->where('collection', $collection)->whereNull('purged_at')->get();

        return $this->facts($rows->all());
    }

    /**
     * A download URL for a ready document (P2-03 D5, P7 = A): valid 60 seconds from now, with the
     * checked type; `inline` only for PDF and images, `attachment` otherwise (and when asked).
     */
    public function documentUrl(DocumentFacts $document, bool $download): string
    {
        $ttl = config('prodmee.files.document_url_ttl_seconds');
        /** @var array<string, array{inline: bool, extension: string}> $types */
        $types = config('prodmee.files.document_types');
        assert(is_int($ttl));
        $type = $types[$document->mimeType] ?? throw new UploadNotFound;
        $name = $document->originalName ?? ('document.'.$type['extension']);
        $disposition = ($type['inline'] && ! $download ? 'inline' : 'attachment')
            .'; filename="'.self::asciiName($name).'"; filename*=UTF-8\'\''.rawurlencode($name);

        return $this->store->signedGet($document->key.'/original', $document->mimeType, $disposition, now()->getTimestamp(), $ttl);
    }

    /** A ready document's bytes (Sícala and auto-fill, in the worker or a turn), or null. */
    public function documentBytes(DocumentFacts $document): ?string
    {
        return $document->ready() ? $this->store->get($document->key.'/original') : null;
    }

    /**
     * A ready text document's text for AI (P2-03 P4 = A; walk fix W1, R1; re-walk fix X4): a CSV, or
     * a Word, PowerPoint or Excel file's text (OfficeText), at most $maxChars of it, with the whole
     * document's length.
     *
     * @return DocumentText|false|null the text; false when the file could not be read (a limit, a
     *                                 damaged part); null when it is not a text type or its object is gone
     */
    public function documentText(DocumentFacts $document, int $maxChars): DocumentText|false|null
    {
        // P2-06 C-S4 (DC-5 = A): a PDF's whole text, kept by the worker or transcribed by AI.
        if ($document->mimeType === 'application/pdf') {
            if (! $document->hasText || ! $document->ready()) {
                return null;
            }
            $text = $this->store->get($document->key.'/text');

            return $text === null ? null : new DocumentText(mb_substr($text, 0, $maxChars, 'UTF-8'), mb_strlen($text, 'UTF-8'));
        }
        if ($document->mimeType !== 'text/csv' && ! OfficeText::reads($document->mimeType)) {
            return null;
        }
        // LEGACY-01 Q6: an Office file or CSV is read in memory here (a Sícala turn), so one over
        // `office_text.file_max_bytes` is not read (Sícala says it could not read it).
        $max = config('prodmee.files.office_text.file_max_bytes');
        if (($document->sizeBytes ?? 0) > (is_int($max) ? $max : 0)) {
            return false;
        }
        $bytes = $this->documentBytes($document);
        if ($bytes === null) {
            return null;
        }
        if ($document->mimeType === 'text/csv') {
            return new DocumentText(mb_substr($bytes, 0, $maxChars, 'UTF-8'), mb_strlen($bytes, 'UTF-8'));
        }

        return OfficeText::extract($document->mimeType, $bytes, $maxChars) ?? false;
    }

    /** @param  Closure(string): void  $handler  fn(fileId), called when an upload of the collection is rejected */
    public function onRejected(string $collection, Closure $handler): void
    {
        $this->collections->onRejected($collection, $handler);
    }

    /** @param  Closure(string, string, string|null, array<string, string>): void  $handler  fn(fileId, ownerId, uploadedBy, context), called when a file becomes ready */
    public function onReady(string $collection, Closure $handler): void
    {
        $this->collections->onReady($collection, $handler);
    }

    /** @param  Closure(list<string>): list<string>  $check  which of these file ids are still referenced */
    public function referencedBy(string $collection, Closure $check): void
    {
        $this->collections->referencedBy($collection, $check);
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<string, DocumentFacts>
     */
    private function facts(array $rows): array
    {
        $facts = [];
        foreach ($rows as $file) {
            if (! $file instanceof CompanyFile && ! $file instanceof UserFile) {
                continue;
            }
            $meta = $file->meta;
            $int = fn (string $k) => is_int($meta[$k] ?? null) ? $meta[$k] : null;
            $facts[$file->id] = new DocumentFacts(
                $file->id,
                $file instanceof CompanyFile ? $file->company_id : '',
                $file->status->value,
                $file->mime_type ?? $file->declared_type,
                $file->size_bytes,
                $file->original_name,
                $int('pages'),
                ($meta['encrypted'] ?? false) === true,
                $file->uploaded_by,
                $file->s3_key,
                $int('width'),
                $int('height'),
                $file->rejection_reason?->value,
                is_string($meta['pdf'] ?? null) ? $meta['pdf'] : null,
                is_string($meta['text'] ?? null) ? $meta['text'] : null,
                ($meta['text_object'] ?? false) === true,
                ($meta['transcribed'] ?? null) === 'ai',
                $int('text_chars'),
                is_array($meta['pages_without_text'] ?? null) ? array_values(array_filter($meta['pages_without_text'], 'is_int')) : [],
                self::transcription($meta['transcription'] ?? null),
                $file->checksum,
                $file instanceof UserFile ? $file->user_id : null,
            );
        }

        return $facts;
    }

    /** @return array{status: string, done: int, pages: int}|null */
    private static function transcription(mixed $value): ?array
    {
        if (! is_array($value) || ! is_string($value['status'] ?? null)) {
            return null;
        }

        return ['status' => $value['status'], 'done' => is_int($value['done'] ?? null) ? $value['done'] : 0, 'pages' => is_int($value['pages'] ?? null) ? $value['pages'] : 0];
    }

    /** The name for the plain `filename=` (ASCII only, no quotes); `filename*` carries the real one. */
    private static function asciiName(string $name): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name) ?? 'document';

        return str_replace(['"', '\\'], '_', $ascii);
    }

    private function state(UserFile|CompanyFile $file): UploadState
    {
        return new UploadState(
            $file->id,
            $file->status->value,
            $file->rejection_reason?->value,
            $file->status === FileStatus::Ready ? $this->urlsFor($file) : null,
        );
    }

    private function urlsFor(UserFile|CompanyFile $file): ImageUrls
    {
        return $this->urlsForKey($file->s3_key);
    }

    private function urlsForKey(string $baseKey): ImageUrls
    {
        $window = config('prodmee.files.url_window_seconds');
        $ttl = config('prodmee.files.url_ttl_seconds');
        assert(is_int($window) && is_int($ttl));
        $start = intdiv(now()->getTimestamp(), $window) * $window;
        $url = fn (string $variant) => $this->store->signedGet($baseKey.'/'.$variant.'.webp', 'image/webp', 'inline', $start, $ttl);

        return new ImageUrls($url('sm'), $url('lg'));
    }
}

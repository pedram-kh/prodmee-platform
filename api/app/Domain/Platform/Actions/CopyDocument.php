<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Jobs\ProcessCompanyFile;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Platform\Services\DocumentFacts;
use App\Domain\Platform\Services\FileCollection;
use App\Domain\Platform\Services\StorageQuota;
use App\Domain\Platform\Storage\ObjectStore;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A ready document copied, server side, into a new file of the current company (P2-06 C-S5, DC-4):
 * a chat file filed into a project's documents. Counted against the current company's quota.
 * - Within the same company (DC-4 = A): the bytes are read and their SHA-256 checked against the
 *   source's; then its objects (and its text, if any) are copied and the facts the worker found are
 *   copied with them: the new file is ready at once.
 * - Into another company (DC-4 = B: a partner filing into the owner's project, inside setter S7):
 *   the object is copied as the new file's upload and processed again by the worker in this (the
 *   owner) company; nothing of the source company is written.
 */
final class CopyDocument
{
    public function __construct(private readonly ObjectStore $store, private readonly CurrentCompany $current, private readonly StorageQuota $quota) {}

    public function __invoke(DocumentFacts $source, FileCollection $collection, string $actorId): CompanyFile
    {
        if (! $source->ready()) {
            throw new RuntimeException('only a ready document is copied');
        }
        $companyId = $this->current->require();
        $this->quota->ensureRoom($source->sizeBytes ?? 0);
        $id = (string) Str::uuid7();
        $file = new CompanyFile([
            'collection' => $collection->name,
            'declared_type' => $source->mimeType,
            'declared_bytes' => $source->sizeBytes ?? 0,
            'uploaded_by' => $actorId,
            's3_key' => CompanyFile::baseKey('company', $companyId, $id),
        ]);
        $file->id = $id;
        $file->original_name = $source->originalName;

        if ($source->companyId !== $companyId) {
            $this->store->copy($source->key.'/original', $file->incomingKey(), $source->mimeType);
            $file->status = FileStatus::Processing;
            $file->size_bytes = $source->sizeBytes;
            $file->save();
            ProcessCompanyFile::dispatch($companyId, $file->id)->afterCommit();

            return $file;
        }

        $bytes = $this->store->get($source->key.'/original');
        if ($bytes === null || ($source->checksum !== null && ! hash_equals($source->checksum, hash('sha256', $bytes)))) {
            throw new RuntimeException('the source document changed or is gone');
        }
        $this->store->copy($source->key.'/original', $file->originalKey(), $source->mimeType);
        $meta = (array) (CompanyFile::query()->findOrFail($source->id)->meta ?? []);
        unset($meta['context'], $meta['transcription']);
        if ($source->hasText) {
            $this->store->copy($source->key.'/text', $file->textKey(), 'text/plain; charset=utf-8');
        } else {
            unset($meta['text_object']);
        }
        $file->forceFill([
            'status' => FileStatus::Ready,
            'mime_type' => $source->mimeType,
            'size_bytes' => strlen($bytes),
            'checksum' => hash('sha256', $bytes),
            'meta' => $meta,
            'processed_at' => now(),
        ])->save();

        return $file;
    }
}

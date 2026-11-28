<?php

namespace App\Domain\Platform\Models;

use App\Domain\Platform\Enums\FileStatus;
use App\Domain\Platform\Enums\RejectionReason;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * What user_files and company_files share (P1-04, P1 = A: two tables, one implementation).
 * Object keys are built by the server only: incoming/<s3_key> while uploading (Staging S-02, TD-027:
 * one prefix, so a bucket lifecycle rule expires abandoned uploads; it was <s3_key>/incoming), then
 * <s3_key>/<variant>.webp for an image, <s3_key>/original for a document (P2-03). No part of a key
 * comes from the client (D4).
 */
trait StoredFile
{
    use HasUuids, SoftDeletes;

    public function initializeStoredFile(): void
    {
        $this->mergeCasts([
            'status' => FileStatus::class,
            'rejection_reason' => RejectionReason::class,
            'declared_bytes' => 'integer',
            'size_bytes' => 'integer',
            'meta' => 'array',
            'processed_at' => 'datetime',
            'purged_at' => 'datetime',
        ]);
        $this->mergeFillable(['collection', 'declared_type', 'declared_bytes', 's3_key', 'uploaded_by']);
    }

    /** The base key of a file: '<user|company>-files/<owner id>/<file id>'. Server-built only. */
    public static function baseKey(string $owner, string $ownerId, string $fileId): string
    {
        return ($owner === 'company' ? 'company-files/' : 'user-files/').$ownerId.'/'.$fileId;
    }

    public function incomingKey(): string
    {
        return 'incoming/'.$this->s3_key;
    }

    /** A document kept as uploaded, after its checks (P2-03). */
    public function originalKey(): string
    {
        return $this->s3_key.'/original';
    }

    /** A PDF's whole text, extracted or transcribed by the worker (P2-06 C-S3, DC-5 = A). */
    public function textKey(): string
    {
        return $this->s3_key.'/text';
    }

    /** A PDF page's thumbnail (P2-06 C-S6). */
    public function pageKey(int $page): string
    {
        return $this->s3_key.'/page-'.$page.'.jpg';
    }

    public function variantKey(string $variant): string
    {
        return $this->s3_key.'/'.$variant.'.webp';
    }

    /** @return list<string> */
    public function variants(): array
    {
        $variants = $this->meta['variants'] ?? [];

        return is_array($variants) ? array_values(array_filter($variants, 'is_string')) : [];
    }

    /** @return list<string> every key this file may have written */
    public function objectKeys(): array
    {
        $keys = [$this->incomingKey(), ...array_map(fn (string $v) => $this->variantKey($v), $this->variants())];
        if (($this->meta['original'] ?? false) === true) {
            $keys[] = $this->originalKey();
        }
        if (($this->meta['text_object'] ?? false) === true) {
            $keys[] = $this->textKey();
        }
        if (isset($this->meta['transcription'])) {
            $keys[] = $this->textKey().'.partial';
        }
        // P2-06 C-S6: a PDF's page thumbnails.
        $thumbs = $this->meta['thumbs'] ?? 0;
        for ($n = 1; is_int($thumbs) && $n <= $thumbs; $n++) {
            $keys[] = $this->pageKey($n);
        }

        return $keys;
    }
}

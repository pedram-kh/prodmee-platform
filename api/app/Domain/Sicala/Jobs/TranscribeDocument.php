<?php

namespace App\Domain\Sicala\Jobs;

use App\Domain\Platform\Services\Files;
use App\Domain\Sicala\Services\Transcriptions;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One batch of a transcription (P2-06 C-S4, QC9 = A, DC-6 = A): on the `ai` queue (its supervisor's
 * timeout 150 s, below `redis-ai`'s retry_after of 180 s), in the document's (owner) company. Tried
 * once: a failed batch stops the transcription where it is, never repeated at the company's cost.
 * The next batch is its own job, so a long document never holds a worker past its timeout.
 */
final class TranscribeDocument implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 140;

    public function __construct(
        private readonly string $companyId,
        private readonly string $fileId,
        private readonly string $userId,
        private readonly string $role,
        private readonly int $from,
    ) {
        $this->onQueue('ai');
    }

    public function companyId(): string
    {
        return $this->companyId;
    }

    public function handle(Files $files, Transcriptions $transcriptions): void
    {
        $document = $files->documents('project_document', [$this->fileId])[$this->fileId] ?? null;
        if ($document === null || ! $document->ready() || ($document->transcription['status'] ?? null) !== 'running') {
            return;
        }
        $next = $transcriptions->batch($document, $this->userId, $this->companyId, $this->role, $this->from);
        if ($next !== null) {
            self::dispatch($this->companyId, $this->fileId, $this->userId, $this->role, $next);
        }
    }
}

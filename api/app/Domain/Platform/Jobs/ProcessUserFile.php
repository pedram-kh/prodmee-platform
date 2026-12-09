<?php

namespace App\Domain\Platform\Jobs;

use App\Domain\Platform\Actions\ProcessUpload;
use App\Domain\Platform\Models\UserFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Processes a person's upload. Runs in no company (setter S2: explicitly none); the payload is one id. */
final class ProcessUserFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** LEGACY-01 Q6: a 500 MB document; under the redis-files connection's retry_after (660 s). */
    public int $timeout = 590;

    public function __construct(public readonly string $fileId)
    {
        // Image processing has its own lane, one at a time (P1-05, P11 = A).
        $this->onQueue('images');
    }

    public function handle(ProcessUpload $process): void
    {
        $file = UserFile::query()->find($this->fileId);
        if ($file instanceof UserFile) {
            $process($file);
        }
    }
}

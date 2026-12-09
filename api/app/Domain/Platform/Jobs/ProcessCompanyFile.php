<?php

namespace App\Domain\Platform\Jobs;

use App\Domain\Platform\Actions\ProcessUpload;
use App\Domain\Platform\Models\CompanyFile;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Processes a company's upload inside that company (setter S2: the job declares its company). */
final class ProcessCompanyFile implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** LEGACY-01 Q6: a 500 MB document; under the redis-files connection's retry_after (660 s). */
    public int $timeout = 590;

    public function __construct(public readonly string $company, public readonly string $fileId)
    {
        // Image processing has its own lane, one at a time (P1-05, P11 = A).
        $this->onQueue('images');
    }

    public function companyId(): string
    {
        return $this->company;
    }

    public function handle(ProcessUpload $process): void
    {
        $file = CompanyFile::query()->find($this->fileId);
        if ($file instanceof CompanyFile) {
            $process($file);
        }
    }
}

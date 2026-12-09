<?php

namespace App\Domain\Platform\Jobs;

use App\Domain\Platform\Services\DocumentPages;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A PDF's page thumbnails (P2-06 C-S6), rendered by the worker on the `images` queue, in the file's company. */
final class RenderDocumentPages implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** LEGACY-01 Q6: a 500 MB document; under the redis-files connection's retry_after (660 s). */
    public int $timeout = 590;

    public function __construct(public readonly string $company, public readonly string $fileId)
    {
        $this->onQueue('images');
    }

    public function companyId(): string
    {
        return $this->company;
    }

    public function handle(DocumentPages $pages): void
    {
        $pages->render($this->fileId);
    }
}

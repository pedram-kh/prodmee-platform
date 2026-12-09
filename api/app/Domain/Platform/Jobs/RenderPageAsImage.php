<?php

namespace App\Domain\Platform\Jobs;

use App\Domain\Platform\Services\DocumentPages;
use App\Support\Tenancy\RunsInCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One page of a PDF rendered as a new image of a collection (P2-06 C-S6: a project's cover), on the
 * `images` queue, in the file's (the owner) company; the image pipeline then processes it.
 */
final class RenderPageAsImage implements RunsInCompany, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** LEGACY-01 Q6: a 500 MB document; under the redis-files connection's retry_after (660 s). */
    public int $timeout = 590;

    /** @param  array<string, string>  $context */
    public function __construct(
        public readonly string $company,
        public readonly string $fileId,
        public readonly int $page,
        public readonly string $collection,
        public readonly string $actorId,
        public readonly array $context,
    ) {
        $this->onQueue('images');
    }

    public function companyId(): string
    {
        return $this->company;
    }

    public function handle(DocumentPages $pages): void
    {
        $pages->pageAsImage($this->fileId, $this->page, $this->collection, $this->actorId, $this->context);
    }
}

<?php

namespace App\Domain\Platform\Jobs;

use App\Domain\Platform\Images\ImageProcessor;
use App\Domain\Platform\Services\FileCollections;
use App\Domain\Platform\Storage\ObjectStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * files:check-worker's job (P1-04 C3): processes <prefix>/incoming exactly as an upload is processed
 * and writes <prefix>/lg.webp. No database rows; runs in no company.
 */
final class CheckImageWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $prefix)
    {
        // Image processing has its own lane, one at a time (P1-05, P11 = A).
        $this->onQueue('images');
    }

    public function handle(ObjectStore $store, ImageProcessor $images, FileCollections $collections): void
    {
        $bytes = $store->get($this->prefix.'/incoming');
        if ($bytes === null) {
            return;
        }
        $result = $images->process($bytes, 'image/jpeg', $collections->get('profile_photo'), 82);
        $store->put($this->prefix.'/lg.webp', $result['variants']['lg'], 'image/webp', 'no-store');
    }
}

<?php

namespace App\Domain\Slate\Http\Resources;

/** Video upload parts for their resource (P2-05): signed URLs to send, or the parts already received. */
final readonly class VideoPartsView
{
    /**
     * @param  list<array{partNumber: int, url: string}>  $urls
     * @param  list<array{partNumber: int, etag: string, size: int}>  $received
     */
    public function __construct(public array $urls, public array $received) {}
}

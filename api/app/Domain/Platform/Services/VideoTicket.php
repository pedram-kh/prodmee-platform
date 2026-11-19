<?php

namespace App\Domain\Platform\Services;

/** A started video upload (P2-05, D-B6): its file id, the size of each part and how many parts. */
final readonly class VideoTicket
{
    public function __construct(public string $id, public int $partBytes, public int $partCount) {}
}

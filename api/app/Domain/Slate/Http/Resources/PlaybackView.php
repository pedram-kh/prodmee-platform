<?php

namespace App\Domain\Slate\Http\Resources;

/** A video's playback URL and when it stops (P2-05). */
final readonly class PlaybackView
{
    public function __construct(public string $url, public string $expiresAt) {}
}

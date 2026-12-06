<?php

namespace App\Domain\Content\Http\Resources;

/** A short-lived link to a material for its resource (P4). */
final readonly class LinkView
{
    /** @param  array{url: string, expiresAt: string, video: bool}  $link */
    public static function of(array $link): self
    {
        return new self($link['url'], $link['expiresAt'], $link['video']);
    }

    public function __construct(public string $url, public string $expiresAt, public bool $video) {}
}

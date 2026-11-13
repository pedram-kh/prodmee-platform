<?php

namespace App\Domain\Platform\Services;

/** Short-lived, window-stable URLs of an image's variants (P6 = A). */
final readonly class ImageUrls
{
    public function __construct(public string $sm, public string $lg) {}

    /** @return array{sm: string, lg: string} */
    public function toArray(): array
    {
        return ['sm' => $this->sm, 'lg' => $this->lg];
    }
}

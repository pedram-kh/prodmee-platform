<?php

namespace App\Domain\Platform\Services;

/**
 * A text document's text for AI (P2-03 re-walk fix X4): at most the cap asked for, and how many
 * characters the whole document has, so a caller that sends a part can say "the first N of M".
 */
final readonly class DocumentText
{
    public function __construct(
        public string $text,
        public int $totalChars,
    ) {}

    public function chars(): int
    {
        return mb_strlen($this->text, 'UTF-8');
    }

    public function cut(): bool
    {
        return $this->totalChars > $this->chars();
    }
}

<?php

namespace App\Domain\Platform\Documents;

/** One poppler run (P2-06 C-S3): its exit code (null when it was stopped), its output and why it stopped. */
final readonly class PopplerResult
{
    public function __construct(
        public ?int $exitCode,
        public string $output,
        public bool $cut,
        public bool $timedOut,
        public string $errors,
    ) {}

    public function ok(): bool
    {
        return $this->exitCode === 0 && ! $this->cut && ! $this->timedOut;
    }
}

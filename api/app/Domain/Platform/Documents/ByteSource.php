<?php

namespace App\Domain\Platform\Documents;

/**
 * The bytes of a document the worker checks (LEGACY-01 Q6): either a string already in memory (a
 * small file, a test) or a file on disk read piece by piece, so a 500 MB document never has to fit
 * in the worker's memory.
 */
interface ByteSource
{
    public function length(): int;

    /** At most $length bytes from $offset (fewer at the end); '' past the end. */
    public function slice(int $offset, int $length): string;
}

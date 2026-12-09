<?php

namespace App\Domain\Platform\Documents;

use RuntimeException;

/**
 * A document on the worker's disk, read piece by piece (LEGACY-01 Q6): the worker streams the upload
 * to a temporary file and checks it there, so its memory stays small whatever the file's size.
 */
final class FileSource implements ByteSource
{
    /** @var resource */
    private $handle;

    private readonly int $length;

    public function __construct(private readonly string $path)
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('cannot open the temporary file');
        }
        $this->handle = $handle;
        $size = filesize($path);
        $this->length = $size === false ? 0 : $size;
    }

    public function __destruct()
    {
        fclose($this->handle);
    }

    public function path(): string
    {
        return $this->path;
    }

    public function length(): int
    {
        return $this->length;
    }

    public function slice(int $offset, int $length): string
    {
        if ($offset >= $this->length || $length < 1) {
            return '';
        }
        fseek($this->handle, max(0, $offset));
        $out = '';
        while (strlen($out) < $length && ! feof($this->handle)) {
            $piece = fread($this->handle, max(1, min($length - strlen($out), 1 << 20)));
            if ($piece === false || $piece === '') {
                break;
            }
            $out .= $piece;
        }

        return $out;
    }
}

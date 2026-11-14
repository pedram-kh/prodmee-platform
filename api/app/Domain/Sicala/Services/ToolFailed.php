<?php

namespace App\Domain\Sicala\Services;

use RuntimeException;

/**
 * A tool that could not do what was asked, with a code the model and the person can read (for
 * example `already_member`). Never an upstream message or a value from the arguments.
 */
final class ToolFailed extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct('sicala.tool.'.$errorCode);
    }
}

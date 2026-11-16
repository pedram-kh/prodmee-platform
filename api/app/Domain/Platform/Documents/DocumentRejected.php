<?php

namespace App\Domain\Platform\Documents;

use App\Domain\Platform\Enums\RejectionReason;
use RuntimeException;

/** The worker refused a document (P2-03, D3, D5). */
final class DocumentRejected extends RuntimeException
{
    public function __construct(public readonly RejectionReason $reason, string $why = '')
    {
        parent::__construct($reason->value.($why === '' ? '' : ': '.$why));
    }
}

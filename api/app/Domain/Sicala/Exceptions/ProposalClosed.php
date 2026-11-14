<?php

namespace App\Domain\Sicala\Exceptions;

use App\Support\Api\ApiError;

/** The proposal was already decided, or has expired */
final class ProposalClosed extends ApiError
{
    public const CODE = 'sicala_proposal_closed';

    public const STATUS = 409;

    public const DESCRIPTION = 'The proposal was already decided, or has expired';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.sicala_proposal_closed');
    }
}

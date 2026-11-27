<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** Initial review and Gut-check each need an approver (P3). */
final class ApproversMissing extends ApiError
{
    public const CODE = 'greenlight_approvers_missing';

    public const STATUS = 409;

    public const DESCRIPTION = 'Initial review and Gut-check each need an approver';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.greenlight_approvers_missing');
    }
}

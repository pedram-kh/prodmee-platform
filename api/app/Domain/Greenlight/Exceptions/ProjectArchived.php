<?php

namespace App\Domain\Greenlight\Exceptions;

use App\Support\Api\ApiError;

/** The project is archived; restore it first (P3). */
final class ProjectArchived extends ApiError
{
    public const CODE = 'project_archived';

    public const STATUS = 409;

    public const DESCRIPTION = 'The project is archived; restore it first';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.project_archived');
    }
}

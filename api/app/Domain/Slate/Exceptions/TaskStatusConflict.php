<?php

namespace App\Domain\Slate\Exceptions;

use App\Support\Api\ApiError;

/** The task is no longer in the status the move started from (CH-010, as a project's stage move). */
final class TaskStatusConflict extends ApiError
{
    public const CODE = 'task_status_conflict';

    public const STATUS = 409;

    public const DESCRIPTION = 'The task is no longer in the status the move started from';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.task_status_conflict');
    }
}

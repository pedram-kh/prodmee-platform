<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The story cannot be changed in its current status (P4). */
final class StoryNotEditable extends ApiError
{
    public const CODE = 'story_not_editable';

    public const STATUS = 409;

    public const DESCRIPTION = 'The story cannot be changed in its current status';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.story_not_editable');
    }
}

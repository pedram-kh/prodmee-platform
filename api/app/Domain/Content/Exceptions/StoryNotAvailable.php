<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The story is not open to offers or requests now (P4 run 2). */
final class StoryNotAvailable extends ApiError
{
    public const CODE = 'story_not_available';

    public const STATUS = 409;

    public const DESCRIPTION = 'The story is not open to offers or requests now';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.story_not_available');
    }
}

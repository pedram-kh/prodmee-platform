<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The story is not published (P4). */
final class StoryNotPublished extends ApiError
{
    public const CODE = 'story_not_published';

    public const STATUS = 409;

    public const DESCRIPTION = 'The story is not published';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.story_not_published');
    }
}

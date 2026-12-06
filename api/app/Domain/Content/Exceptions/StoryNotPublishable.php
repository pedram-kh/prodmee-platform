<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The story is missing what publishing needs (P4). */
final class StoryNotPublishable extends ApiError
{
    public const CODE = 'story_not_publishable';

    public const STATUS = 422;

    public const DESCRIPTION = 'The story is missing what publishing needs';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.story_not_publishable');
    }
}

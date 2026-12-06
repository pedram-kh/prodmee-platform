<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** The story is not withdrawn by Prodmee (P4). */
final class StoryNotWithdrawn extends ApiError
{
    public const CODE = 'story_not_withdrawn';

    public const STATUS = 409;

    public const DESCRIPTION = 'The story is not withdrawn by Prodmee';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.story_not_withdrawn');
    }
}

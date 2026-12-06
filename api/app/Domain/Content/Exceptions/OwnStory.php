<?php

namespace App\Domain\Content\Exceptions;

use App\Support\Api\ApiError;

/** You cannot request access to or make an offer on a story you wrote (P4 run 2). */
final class OwnStory extends ApiError
{
    public const CODE = 'own_story';

    public const STATUS = 403;

    public const DESCRIPTION = 'You cannot request access to or make an offer on a story you wrote';

    public function __construct()
    {
        parent::__construct(self::CODE, self::STATUS, 'errors.own_story');
    }
}

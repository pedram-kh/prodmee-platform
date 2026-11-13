<?php

namespace App\Domain\Platform\Actions;

use App\Support\Api\RateLimited;
use Illuminate\Support\Facades\RateLimiter;

/** Upload requests per user per hour per collection (P16 = A): each creates a row and a signed form. */
final class UploadLimits
{
    public function hit(string $collection, string $actorId): void
    {
        $limit = config('prodmee.files.uploads_per_hour');
        assert(is_int($limit));
        $key = 'uploads:'.$collection.':'.$actorId;
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new RateLimited(RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 3600);
    }
}

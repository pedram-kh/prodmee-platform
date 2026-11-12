<?php

namespace Prodmee\OpenApi;

use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Str;

/**
 * Documents 429 rate_limited on every route that has a `throttle:` middleware; Scramble does not
 * infer it (P1-01, inventory I5).
 */
final class ThrottleResponseExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $throttled = collect($routeInfo->route->gatherMiddleware())
            ->contains(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, 'throttle:'));

        if ($throttled) {
            $operation->addResponse(ErrorResponses::make(429, 'Too many requests (see Retry-After)', ['rate_limited']));
        }
    }
}

<?php

namespace App\Domain\Admin\Http\Middleware;

use App\Domain\Identity\Services\PlatformAdmins;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The admin area exists only for platform admins (P1-07, D2): for anyone else every admin route is
 * a 404, so the area cannot be discovered. The role is read on every request, so a demoted admin
 * loses access at once, whatever their token passed before.
 */
final class RequirePlatformAdmin
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! PlatformAdmins::is($request)) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}

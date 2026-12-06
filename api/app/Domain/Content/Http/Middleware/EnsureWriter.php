<?php

namespace App\Domain\Content\Http\Middleware;

use App\Domain\Content\Exceptions\NotAWriter;
use App\Domain\Content\Models\WriterProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * P4: the writer's routes (alias `writer`). The signed-in person must have the writer persona
 * (active or paused); it is handed to the controller as the request attribute `writer`. These
 * routes run with no current company: `X-Company` is ignored (tenancy.md P4).
 */
final class EnsureWriter
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->user()?->getAuthIdentifier();
        $writer = is_string($id) ? WriterProfile::query()->where('user_id', $id)->first() : null;
        if ($writer === null) {
            throw new NotAWriter;
        }
        $request->attributes->set('writer', $writer);

        return $next($request);
    }
}

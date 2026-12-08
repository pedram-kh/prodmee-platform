<?php

namespace App\Domain\Content\Http\Middleware;

use App\Domain\Content\Services\ContentGate;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * CH-012 (H2): the content marketplace's routes (alias `content`). `content:writers` for the writer's
 * side (the Content door, becoming a writer, sign-up), by the global value; `content:company` for the
 * company's Content, by the current company's value (after the `company` middleware). Off: 404, as if
 * the route did not exist. Every content route sits behind it (ContentRoutesArchTest).
 */
final class EnsureContentEnabled
{
    public function __construct(private readonly ContentGate $gate, private readonly CurrentCompany $current) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $side = 'writers'): Response
    {
        $open = $side === 'company' ? $this->gate->forCompany($this->current->id()) : $this->gate->writers();
        if (! $open) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}

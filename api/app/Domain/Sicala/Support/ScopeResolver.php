<?php

namespace App\Domain\Sicala\Support;

use App\Domain\Sicala\Services\ToolContext;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * The scope of a Sícala request (P1-06, D7): the company routes run inside the current company (set
 * by the company middleware, with the member's role); the /me routes are personal. P4 run 3: the
 * /me/content/sicala routes (behind the writer middleware) are the Content door, set by the route
 * itself, never by input.
 */
final class ScopeResolver
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function scope(Request $request): Scope
    {
        $id = $this->user($request)->getAuthIdentifier();
        $userId = is_string($id) ? $id : '';
        $companyId = $this->current->id();

        if ($companyId !== null) {
            return Scope::company($userId, $companyId, (string) $this->current->role());
        }

        return str_starts_with((string) $request->route()?->getName(), self::CONTENT_ROUTES) ? Scope::content($userId) : Scope::personal($userId);
    }

    public const CONTENT_ROUTES = 'v1.me.content.sicala.';

    public function context(Request $request, Scope $scope): ToolContext
    {
        return new ToolContext($this->user($request), $scope->userId, $scope->companyId, $scope->role, null, $scope->isContent());
    }

    private function user(Request $request): Authenticatable
    {
        $user = $request->user();
        assert($user instanceof Authenticatable);

        return $user;
    }
}

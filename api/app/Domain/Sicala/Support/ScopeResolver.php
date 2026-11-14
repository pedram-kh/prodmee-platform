<?php

namespace App\Domain\Sicala\Support;

use App\Domain\Sicala\Services\ToolContext;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * The scope of a Sícala request (P1-06, D7): the company routes run inside the current company (set
 * by the company middleware, with the member's role); the /me routes are personal.
 */
final class ScopeResolver
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function scope(Request $request): Scope
    {
        $id = $this->user($request)->getAuthIdentifier();
        $userId = is_string($id) ? $id : '';
        $companyId = $this->current->id();

        return $companyId === null ? Scope::personal($userId) : Scope::company($userId, $companyId, (string) $this->current->role());
    }

    public function context(Request $request, Scope $scope): ToolContext
    {
        return new ToolContext($this->user($request), $scope->userId, $scope->companyId, $scope->role);
    }

    private function user(Request $request): Authenticatable
    {
        $user = $request->user();
        assert($user instanceof Authenticatable);

        return $user;
    }
}

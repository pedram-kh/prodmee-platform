<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Http\Requests\AdminListRequest;
use App\Domain\Identity\Services\AccountGuard\CannotDisableSelf;
use App\Domain\Identity\Services\AccountGuard\LastOwnerOfCompanies;
use App\Domain\Identity\Services\AccountGuard\LastPlatformAdmin;
use App\Domain\Identity\Services\AdminUsers;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The console's accounts (P1-07, D4): find, disable, enable. A disabled account is signed out
 * everywhere at once. Refused: your own account, the last platform admin, and the last owner of any
 * company (TD-021); the user's companies are listed owned-first so the admin sees why.
 */
final class UsersController extends Controller
{
    public function __construct(private readonly AdminUsers $users) {}

    /**
     * Accounts, newest first; `query` searches name and email.
     *
     * @response array{data: list<array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, companies: int, createdAt: string}>, meta: array{nextCursor: string|null}}
     */
    public function index(AdminListRequest $request): JsonResponse
    {
        $page = $this->users->page($request->filter('query'), $request->filter('cursor'), $request->limit());

        return response()->json(['data' => $page['items'], 'meta' => ['nextCursor' => $page['nextCursor']]]);
    }

    /**
     * One account and its companies (owned first).
     *
     * @response array{data: array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, createdAt: string, memberships: list<array{companyId: string, name: string, companyStatus: string, role: string, status: string, lastOwner: bool}>}}
     */
    public function show(string $user): JsonResponse
    {
        return response()->json(['data' => $this->users->find($user) ?? throw new NotFoundHttpException]);
    }

    /**
     * Disable an account and sign it out everywhere. Needs a fresh second factor.
     *
     * @response array{data: array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, createdAt: string, memberships: list<array{companyId: string, name: string, companyStatus: string, role: string, status: string, lastOwner: bool}>}}
     */
    #[ApiErrors(CannotDisableSelf::class, LastPlatformAdmin::class, LastOwnerOfCompanies::class)]
    public function disable(Request $request, string $user): JsonResponse
    {
        if ($this->users->find($user) === null) {
            throw new NotFoundHttpException;
        }
        $this->users->disable($user, self::actor($request));

        return response()->json(['data' => $this->users->find($user)]);
    }

    /**
     * Enable a disabled account again; it signs in with an email code. Needs a fresh second factor.
     *
     * @response array{data: array{id: string, name: string, displayName: string|null, email: string, status: string, platformAdmin: bool, createdAt: string, memberships: list<array{companyId: string, name: string, companyStatus: string, role: string, status: string, lastOwner: bool}>}}
     */
    public function enable(Request $request, string $user): JsonResponse
    {
        if ($this->users->find($user) === null) {
            throw new NotFoundHttpException;
        }
        $this->users->enable($user, self::actor($request));

        return response()->json(['data' => $this->users->find($user)]);
    }

    private static function actor(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : '';
    }
}

<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Content\Services\ContentGate;
use App\Domain\Tenancy\Queries\MyCompanies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The companies the signed-in user can switch to (allowlist X10). No X-Company needed. CH-012 (H2a):
 * each with `contentEnabled`, whether the company's Content exists (global AND not kept out).
 */
final class MyCompaniesController extends Controller
{
    /**
     * @response array{data: list<array{id: string, name: string, role: string, logo: array{sm: string, lg: string}|null, contentEnabled: bool}>}
     */
    public function __invoke(Request $request, MyCompanies $companies, ContentGate $content): JsonResponse
    {
        $user = $request->user();
        assert($user !== null);
        $userId = $user->getAuthIdentifier();
        assert(is_string($userId));

        return response()->json(['data' => array_map(
            fn (array $company): array => [...$company, 'contentEnabled' => $content->forCompany($company['id'])],
            $companies->for($userId),
        )]);
    }
}

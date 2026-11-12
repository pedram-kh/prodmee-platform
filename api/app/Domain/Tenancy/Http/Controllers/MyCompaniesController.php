<?php

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Queries\MyCompanies;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The companies the signed-in user can switch to (allowlist X10). No X-Company needed.
 */
final class MyCompaniesController extends Controller
{
    public function __invoke(Request $request, MyCompanies $companies): JsonResponse
    {
        $user = $request->user();
        assert($user !== null);
        $userId = $user->getAuthIdentifier();
        assert(is_string($userId));

        return response()->json(['data' => $companies->for($userId)]);
    }
}

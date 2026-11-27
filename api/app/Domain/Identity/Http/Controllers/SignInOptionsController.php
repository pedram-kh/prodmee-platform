<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Services\FixedCode;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * What the sign-in page shows before anyone is signed in (CH-005).
 *
 * `fixedCode`: whether this environment accepts the staging fixed code (R4g: the page shows a
 * "Staging" marker). Never the code itself.
 */
final class SignInOptionsController extends Controller
{
    public function __invoke(FixedCode $fixedCode): JsonResponse
    {
        return response()->json(['data' => ['fixedCode' => $fixedCode->enabled()]]);
    }
}

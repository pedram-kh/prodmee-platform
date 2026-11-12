<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Http\Requests\RequestLoginCodeRequest;
use App\Domain\Identity\Jobs\SendLoginCode;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Request a sign-in code by email.
 *
 * Always answers 202 with the same body, whether or not the email has an account. The code is
 * created and mailed in the background (P1-01, D4).
 */
final class RequestLoginCodeController extends Controller
{
    public function __invoke(RequestLoginCodeRequest $request): JsonResponse
    {
        SendLoginCode::dispatch($request->email());

        return response()->json(['data' => ['status' => 'accepted']], 202);
    }
}

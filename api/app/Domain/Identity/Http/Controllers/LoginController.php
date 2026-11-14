<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Actions\AttemptLogin;
use App\Domain\Identity\Exceptions\InvalidLoginCode;
use App\Domain\Identity\Http\Requests\LoginRequest;
use App\Domain\Identity\Http\Resources\UserResource;
use App\Domain\Identity\Services\Devices;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;

/**
 * Sign in with an email and the code that was mailed to it.
 *
 * Returns a bearer token valid for 30 days. Every failure gives the same 422 invalid_code.
 */
final class LoginController extends Controller
{
    #[ApiErrors(InvalidLoginCode::class)]
    public function __invoke(LoginRequest $request, AttemptLogin $attempt): JsonResponse
    {
        [$label, $country] = Devices::describe($request);
        [$user, $token] = $attempt($request->email(), $request->code(), $label, $country);

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresAt' => $token->accessToken->expires_at?->toIso8601ZuluString(),
                'user' => new UserResource($user),
            ],
        ]);
    }
}

<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Actions\CompleteSignup;
use App\Domain\Identity\Exceptions\InvalidLoginCode;
use App\Domain\Identity\Http\Requests\SignupRequest;
use App\Domain\Identity\Http\Requests\SignupVerifyRequest;
use App\Domain\Identity\Http\Resources\UserResource;
use App\Domain\Identity\Jobs\SendSignupCode;
use App\Domain\Identity\Services\Devices;
use App\Domain\Platform\Services\Flags;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;

/**
 * Writer self sign-up (P4, Clearance Q3), only while `signup.open` is on (404 otherwise).
 */
final class SignupController extends Controller
{
    public function __construct(private readonly Flags $flags) {}

    /**
     * Ask for a sign-up code.
     *
     * Always answers 202 with the same body, whether or not the email has an account; the work is
     * done in the background. No account is created here.
     */
    public function request(SignupRequest $request): JsonResponse
    {
        abort_unless($this->flags->signupOpen(), 404);
        SendSignupCode::dispatch($request->email(), $request->locale());

        return response()->json(['data' => ['status' => 'accepted']], 202);
    }

    /**
     * Finish signing up with the code.
     *
     * Creates the account, its writer persona and a 30-day token, only after the code is checked.
     * Every failure gives the same 422 invalid_code.
     */
    #[ApiErrors(InvalidLoginCode::class)]
    public function verify(SignupVerifyRequest $request, CompleteSignup $complete): JsonResponse
    {
        abort_unless($this->flags->signupOpen(), 404);
        [$label, $country] = Devices::describe($request);
        [$user, $token] = $complete($request->email(), $request->code(), $request->name(), $request->penName(), $request->locale(), $label, $country);

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresAt' => $token->accessToken->expires_at?->toIso8601ZuluString(),
                'user' => new UserResource($user),
            ],
        ], 201);
    }
}

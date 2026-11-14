<?php

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Http\Requests\SecondFactorCodeRequest;
use App\Domain\Identity\Services\SecondFactor\AlreadyEnrolled;
use App\Domain\Identity\Services\SecondFactor\EnrolmentClosed;
use App\Domain\Identity\Services\SecondFactor\SecondFactorInvalid;
use App\Domain\Identity\Services\SecondFactor\SecondFactorLocked;
use App\Domain\Identity\Services\SecondFactors;
use App\Http\Controllers\Controller;
use App\Support\Api\Attributes\ApiErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The platform admin's second factor (P1-07, D5): status, enrol, confirm, verify. These four routes
 * are the only admin routes reachable before the second factor is passed. The secret is returned by
 * enrol only, before confirmation; never afterwards (C1).
 */
final class SecondFactorController extends Controller
{
    public function __construct(private readonly SecondFactors $factors) {}

    /**
     * Whether you are enrolled, whether enrolment is open, and until when this device's pass lasts.
     *
     * @response array{data: array{enrolled: bool, enrolmentOpen: bool, verifiedUntil: string|null, lockedUntil: string|null}}
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->factors->statusFor($request)]);
    }

    /**
     * A new secret for your authenticator app, shown this once (only while enrolment is open).
     *
     * @response array{data: array{secret: string, uri: string}}
     */
    #[ApiErrors(EnrolmentClosed::class, AlreadyEnrolled::class)]
    public function enrol(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->factors->enrolFor($request)]);
    }

    /**
     * Confirms enrolment with a first code. This device passes; the recovery codes are returned this once.
     *
     * @response array{data: array{recoveryCodes: list<string>}}
     */
    #[ApiErrors(EnrolmentClosed::class, AlreadyEnrolled::class, SecondFactorInvalid::class, SecondFactorLocked::class)]
    public function confirm(SecondFactorCodeRequest $request): JsonResponse
    {
        return response()->json(['data' => ['recoveryCodes' => $this->factors->confirmFor($request, (string) $request->code())]]);
    }

    /**
     * This device passes the second factor, with a code from the app or a recovery code.
     *
     * @response array{data: array{enrolled: bool, enrolmentOpen: bool, verifiedUntil: string|null, lockedUntil: string|null}}
     */
    #[ApiErrors(SecondFactorInvalid::class, SecondFactorLocked::class)]
    public function verify(SecondFactorCodeRequest $request): JsonResponse
    {
        $this->factors->verifyFor($request, $request->code(), $request->recoveryCode());

        return response()->json(['data' => $this->factors->statusFor($request)]);
    }
}

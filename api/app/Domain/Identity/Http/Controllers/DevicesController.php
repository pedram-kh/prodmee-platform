<?php

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Services\Devices;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Your signed-in devices (P1-07, D6; TD-015, TD-032): where you are signed in, and signing any of
 * them out, or all the others.
 */
final class DevicesController extends Controller
{
    public function __construct(private readonly Devices $devices) {}

    /**
     * Your devices, newest first; the one you are using is `current`.
     *
     * @response array{data: list<array{id: string, deviceLabel: string|null, countryCode: string|null, signedInAt: string, lastUsedAt: string|null, expiresAt: string|null, current: bool}>}
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->devices->listFor($request)]);
    }

    /** Sign one of your devices out (it must sign in again). */
    public function destroy(Request $request, string $device): Response
    {
        $this->devices->signOut($request, $device);

        return response()->noContent();
    }

    /**
     * Sign out every device but this one.
     *
     * @response array{data: array{signedOut: int}}
     */
    public function signOutOthers(Request $request): JsonResponse
    {
        return response()->json(['data' => ['signedOut' => $this->devices->signOutOthers($request)]]);
    }
}

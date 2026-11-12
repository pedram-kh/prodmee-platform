<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Liveness: the API process is up and answering. Touches no database, Redis or storage, so a
 * dependency outage does not make the load balancer drain the API (P0-03, S3; closes TD-003).
 * Readiness of the dependencies is /api/v1/health.
 */
final class LiveController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => ['status' => 'ok']]);
    }
}

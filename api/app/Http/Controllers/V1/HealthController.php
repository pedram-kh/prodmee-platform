<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Support\Health\HealthReport;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/health — reports database, Redis and storage as ok/failing.
 *
 * 200 when every check is ok, 503 when any is failing. The body keeps the success
 * envelope in both cases because it is a status report, not an error (P0-01, P4 = A).
 */
final class HealthController extends Controller
{
    public function __invoke(HealthReport $report): JsonResponse
    {
        $result = $report->run();

        return response()->json(
            ['data' => $result],
            $result['status'] === HealthReport::OK ? 200 : 503,
        );
    }
}

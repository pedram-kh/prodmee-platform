<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Support\Health\HealthReport;
use Illuminate\Http\JsonResponse;

/**
 * Reports database, Redis and storage as ok or failing.
 *
 * 200 when every check is ok, 503 when any is failing. The body keeps the success envelope in
 * both cases because it is a status report, not an error (04-API-DESIGN, "Health endpoint").
 * The two explicit returns let Scramble document both responses (P0-02, inventory I2).
 */
final class HealthController extends Controller
{
    public function __invoke(HealthReport $report): JsonResponse
    {
        $result = $report->run();

        if ($result['status'] === HealthReport::OK) {
            return response()->json(['data' => $result]);
        }

        return response()->json(['data' => $result], 503);
    }
}

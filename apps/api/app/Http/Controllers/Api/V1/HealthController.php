<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Health\HealthChecker;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/health
 *
 * 200 when every dependency is reachable, 503 when any is not, so load
 * balancers and uptime monitors can act on the status code alone.
 */
class HealthController extends Controller
{
    public function __invoke(HealthChecker $checker): JsonResponse
    {
        $result = $checker->run();

        return response()
            ->json([
                'status' => $result['status'],
                'service' => 'ytp-api',
                'version' => config('app.version'),
                'timestamp' => now()->toIso8601ZuluString(),
                'checks' => ['app' => ['status' => 'ok']] + $result['checks'],
            ], $result['status'] === 'ok' ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}

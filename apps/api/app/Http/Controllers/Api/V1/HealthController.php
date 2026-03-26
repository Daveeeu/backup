<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Health\HealthCheckService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class HealthController extends Controller
{
    public function __invoke(HealthCheckService $healthCheckService): JsonResponse
    {
        return response()->json($healthCheckService->summary());
    }

    public function live(HealthCheckService $healthCheckService): JsonResponse
    {
        return response()->json($healthCheckService->liveness());
    }

    public function ready(HealthCheckService $healthCheckService): JsonResponse
    {
        $payload = $healthCheckService->readiness();

        return response()->json(
            [
                'status' => $payload['status'],
                'service' => 'api',
                'timestamp' => now()->toIso8601String(),
                'dependencies' => $payload['dependencies'],
            ],
            $payload['status'] === 'ok'
                ? Response::HTTP_OK
                : Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}

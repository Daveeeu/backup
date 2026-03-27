<?php

namespace App\Http\Controllers\Api\V1\Internal;

use App\Application\Internal\ManagedStorage\Services\ManagedStorageMonitoringService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Internal\ManagedStorage\ManagedStorageMonitoringRequest;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class ManagedStorageMonitoringController extends Controller
{
    public function overview(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: [
                'overview' => $monitoring->overview($request->validated()),
            ],
            message: 'Managed storage internal overview retrieved.',
        );
    }

    public function workspaces(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: $monitoring->workspaces($request->validated()),
            message: 'Managed storage workspace list retrieved.',
        );
    }

    public function usageLeaderboard(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: $monitoring->usageLeaderboard($request->validated()),
            message: 'Managed storage usage leaderboard retrieved.',
        );
    }

    public function acceptanceSummary(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: [
                'summary' => $monitoring->acceptanceSummary($request->validated()),
            ],
            message: 'Managed storage acceptance summary retrieved.',
        );
    }

    public function expiringArtifacts(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: $monitoring->expiringArtifacts($request->validated()),
            message: 'Managed storage expiring artifacts retrieved.',
        );
    }

    public function purgeQueue(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: $monitoring->purgeQueue($request->validated()),
            message: 'Managed storage purge queue retrieved.',
        );
    }

    public function auditSummary(
        ManagedStorageMonitoringRequest $request,
        ManagedStorageMonitoringService $monitoring,
    ): JsonResponse {
        return ApiResponse::success(
            data: [
                'summary' => $monitoring->auditSummary($request->validated()),
            ],
            message: 'Managed storage audit summary retrieved.',
        );
    }
}

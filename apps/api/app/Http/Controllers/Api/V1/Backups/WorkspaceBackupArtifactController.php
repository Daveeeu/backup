<?php

namespace App\Http\Controllers\Api\V1\Backups;

use App\Application\Backups\Services\BackupArtifactRetentionService;
use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BackupArtifactResource;
use App\Models\BackupArtifact;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceBackupArtifactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [BackupArtifact::class, $workspace]);

        $limit = min(max((int) $request->integer('limit', 20), 1), 100);
        $backupJobId = trim((string) $request->query('backup_job_id', ''));
        $backupPolicyId = $request->integer('backup_policy_id');

        $query = $workspace->backupArtifacts()
            ->with(['job', 'policy', 'agent'])
            ->latest('uploaded_at')
            ->latest('id');

        if ($backupJobId !== '') {
            $query->whereHas('job', fn ($jobQuery) => $jobQuery->where('public_id', $backupJobId));
        }

        if ($backupPolicyId > 0) {
            $query->where('backup_policy_id', $backupPolicyId);
        }

        return ApiResponse::success(
            data: [
                'backup_artifacts' => BackupArtifactResource::collection(
                    $query->limit($limit)->get()
                ),
            ],
            message: 'Backup artifacts retrieved.',
        );
    }

    public function retentionSummary(
        Request $request,
        BackupArtifactRetentionService $artifactRetention,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [BackupArtifact::class, $workspace]);

        $windowDays = min(max((int) $request->integer('window_days', 7), 1), 90);

        return ApiResponse::success(
            data: [
                'summary' => $artifactRetention->retentionSummary($workspace, $windowDays),
            ],
            message: 'Backup artifact retention summary retrieved.',
        );
    }

    public function expiring(
        Request $request,
        BackupArtifactRetentionService $artifactRetention,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [BackupArtifact::class, $workspace]);

        $limit = min(max((int) $request->integer('limit', 20), 1), 100);
        $windowDays = min(max((int) $request->integer('window_days', 7), 1), 90);
        $includeExpired = $request->boolean('include_expired', true);

        return ApiResponse::success(
            data: [
                'backup_artifacts' => BackupArtifactResource::collection(
                    $artifactRetention->expiringArtifacts(
                        workspace: $workspace,
                        windowDays: $windowDays,
                        limit: $limit,
                        includeExpired: $includeExpired,
                    )
                ),
            ],
            message: 'Expiring backup artifacts retrieved.',
        );
    }

    public function purgeHistory(
        Request $request,
        BackupArtifactRetentionService $artifactRetention,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [BackupArtifact::class, $workspace]);

        $limit = min(max((int) $request->integer('limit', 30), 1), 100);
        $status = trim((string) $request->query('purge_status', ''));

        return ApiResponse::success(
            data: [
                'backup_artifacts' => BackupArtifactResource::collection(
                    $artifactRetention->purgeHistory(
                        workspace: $workspace,
                        limit: $limit,
                        status: $status !== '' ? BackupArtifactPurgeStatus::from($status) : null,
                    )
                ),
            ],
            message: 'Backup artifact purge history retrieved.',
        );
    }

    private function currentWorkspace(Request $request): Workspace
    {
        $workspace = $request->user()->load('currentWorkspace')->currentWorkspace;

        if ($workspace === null) {
            throw new HttpException(409, 'No active workspace selected.');
        }

        return $workspace;
    }
}

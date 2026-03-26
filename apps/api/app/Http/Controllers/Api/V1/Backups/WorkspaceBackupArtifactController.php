<?php

namespace App\Http\Controllers\Api\V1\Backups;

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

    private function currentWorkspace(Request $request): Workspace
    {
        $workspace = $request->user()->load('currentWorkspace')->currentWorkspace;

        if ($workspace === null) {
            throw new HttpException(409, 'No active workspace selected.');
        }

        return $workspace;
    }
}

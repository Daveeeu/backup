<?php

namespace App\Http\Controllers\Api\V1\Backups;

use App\Http\Controllers\Controller;
use App\Domain\Backups\Enums\BackupJobType;
use App\Http\Resources\Api\V1\BackupJobResource;
use App\Models\BackupJob;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BackupJobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [BackupJob::class, $workspace]);

        $limit = min(max((int) $request->integer('limit', 20), 1), 100);
        $backupPolicyId = $request->integer('backup_policy_id');
        $agentId = $request->integer('agent_id');
        $status = trim((string) $request->query('status', ''));

        $query = $workspace->backupJobs()
            ->with(['policy', 'agent', 'attempts', 'artifacts'])
            ->where('job_type', BackupJobType::BackupDatabase)
            ->latest();

        if ($backupPolicyId > 0) {
            $query->where('backup_policy_id', $backupPolicyId);
        }

        if ($agentId > 0) {
            $query->where('agent_id', $agentId);
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        return ApiResponse::success(
            data: [
                'backup_jobs' => BackupJobResource::collection(
                    $query->limit($limit)->get()
                ),
            ],
            message: 'Backup jobs retrieved.',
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

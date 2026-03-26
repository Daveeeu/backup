<?php

namespace App\Http\Controllers\Api\V1\Restores;

use App\Application\Restores\Actions\ApproveRestoreJobAction;
use App\Application\Restores\Actions\RejectRestoreJobAction;
use App\Application\Restores\Actions\RequestRestoreJobAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Restores\ApproveRestoreJobRequest;
use App\Http\Requests\Api\V1\Restores\RejectRestoreJobRequest;
use App\Http\Requests\Api\V1\Restores\StoreRestoreJobRequest;
use App\Http\Resources\Api\V1\RestoreJobResource;
use App\Models\RestoreJob;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceRestoreJobController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [RestoreJob::class, $workspace]);

        $limit = min(max((int) $request->integer('limit', 20), 1), 100);
        $status = trim((string) $request->query('status', ''));
        $backupArtifactId = trim((string) $request->query('backup_artifact_id', ''));
        $agentId = $request->integer('agent_id');

        $query = $workspace->restoreJobs()
            ->with($this->relations())
            ->latest();

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($backupArtifactId !== '') {
            $query->whereHas('artifact', fn ($artifactQuery) => $artifactQuery->where('public_id', $backupArtifactId));
        }

        if ($agentId > 0) {
            $query->where('agent_id', $agentId);
        }

        return ApiResponse::success(
            data: [
                'restore_jobs' => RestoreJobResource::collection(
                    $query->limit($limit)->get()
                ),
            ],
            message: 'Restore jobs retrieved.',
        );
    }

    public function store(
        StoreRestoreJobRequest $request,
        RequestRestoreJobAction $requestRestoreJob,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('create', [RestoreJob::class, $workspace]);

        $restoreJob = $requestRestoreJob(
            workspace: $workspace,
            actor: $request->user(),
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'restore_job' => new RestoreJobResource($restoreJob),
            ],
            message: 'Restore request created successfully.',
            status: 201,
        );
    }

    public function approve(
        ApproveRestoreJobRequest $request,
        string $restoreJobPublicId,
        ApproveRestoreJobAction $approveRestoreJob,
    ): JsonResponse {
        $restoreJob = $this->restoreJob($request, $restoreJobPublicId);

        $this->authorize('approve', $restoreJob);

        $restoreJob = $approveRestoreJob(
            restoreJob: $restoreJob,
            actor: $request->user(),
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'restore_job' => new RestoreJobResource($restoreJob),
            ],
            message: 'Restore request approved and queued.',
        );
    }

    public function reject(
        RejectRestoreJobRequest $request,
        string $restoreJobPublicId,
        RejectRestoreJobAction $rejectRestoreJob,
    ): JsonResponse {
        $restoreJob = $this->restoreJob($request, $restoreJobPublicId);

        $this->authorize('reject', $restoreJob);

        $restoreJob = $rejectRestoreJob(
            restoreJob: $restoreJob,
            actor: $request->user(),
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'restore_job' => new RestoreJobResource($restoreJob),
            ],
            message: 'Restore request rejected.',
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

    private function restoreJob(Request $request, string $restoreJobPublicId): RestoreJob
    {
        return $this->currentWorkspace($request)
            ->restoreJobs()
            ->with($this->relations())
            ->where('public_id', $restoreJobPublicId)
            ->firstOrFail();
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'artifact.job',
            'artifact.policy',
            'artifact.agent',
            'target',
            'agent',
            'requestedBy',
            'approvedBy',
            'rejectedBy',
            'executionJob',
        ];
    }
}

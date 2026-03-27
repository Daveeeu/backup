<?php

namespace App\Http\Controllers\Api\V1\Backups;

use App\Application\Agents\Actions\AuthenticateAgentIdentityAction;
use App\Application\Agents\Actions\RecordAgentCheckInAction;
use App\Application\Backups\Actions\CompleteBackupJobAction;
use App\Application\Backups\Actions\FailBackupJobAction;
use App\Application\Backups\Actions\MarkBackupJobStartedAction;
use App\Application\Backups\Actions\PollAgentBackupJobsAction;
use App\Application\Backups\Actions\RegisterBackupArtifactAction;
use App\Application\Backups\Actions\RejectBackupJobDispatchAction;
use App\Application\Backups\Actions\UpdateBackupJobProgressAction;
use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Backups\BackupJobProgressRequest;
use App\Http\Requests\Api\V1\Backups\CompleteBackupJobRequest;
use App\Http\Requests\Api\V1\Backups\FailBackupJobRequest;
use App\Http\Requests\Api\V1\Backups\PollBackupJobsRequest;
use App\Http\Requests\Api\V1\Backups\StoreBackupArtifactRequest;
use App\Http\Resources\Api\V1\AgentBackupJobResource;
use App\Http\Resources\Api\V1\BackupArtifactResource;
use App\Http\Resources\Api\V1\BackupJobResource;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\BackupJob;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class AgentBackupJobController extends Controller
{
    public function poll(
        PollBackupJobsRequest $request,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        PollAgentBackupJobsAction $pollAgentBackupJobs,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $jobs = $pollAgentBackupJobs(
            $agent,
            min(
                max((int) ($request->validated()['limit'] ?? config('backups.poll_limit_default', 3)), 1),
                (int) config('backups.poll_limit_max', 10),
            ),
        );

        return ApiResponse::success(
            data: [
                'jobs' => AgentBackupJobResource::collection($jobs),
            ],
            message: 'Agent job poll completed.',
        );
    }

    public function start(
        Request $request,
        string $jobPublicId,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        ManagedStorageBackupEligibilityService $managedStorageBackups,
        RejectBackupJobDispatchAction $rejectBackupJobDispatch,
        MarkBackupJobStartedAction $markBackupJobStarted,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $job = $this->jobForAgent($agent, $jobPublicId);

        if (! in_array($job->status->value, ['pending', 'dispatched', 'running'], true)) {
            throw new ConflictHttpException('Backup job cannot be started in its current state.');
        }

        try {
            $managedStorageBackups->ensureJobDispatchable($job);
        } catch (Throwable $throwable) {
            $rejectBackupJobDispatch(
                job: $job,
                throwable: $throwable,
                reason: 'agent_start_preflight_failed',
            );

            throw $throwable;
        }

        $job = $markBackupJobStarted($agent, $job);

        return ApiResponse::success(
            data: [
                'job' => new BackupJobResource($job),
            ],
            message: 'Backup job marked as started.',
        );
    }

    public function progress(
        BackupJobProgressRequest $request,
        string $jobPublicId,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        UpdateBackupJobProgressAction $updateBackupJobProgress,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $job = $updateBackupJobProgress(
            $agent,
            $this->jobForAgent($agent, $jobPublicId),
            $request->validated(),
        );

        return ApiResponse::success(
            data: [
                'job' => new BackupJobResource($job),
            ],
            message: 'Backup job progress updated.',
        );
    }

    public function secrets(
        Request $request,
        string $jobPublicId,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        JobSecretReferenceService $jobSecretReferences,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $job = $this->jobForAgent($agent, $jobPublicId);
        $secrets = $jobSecretReferences->resolveForAgent($job, $agent);

        return ApiResponse::success(
            data: [
                'secret_reference' => $job->secretReference === null ? null : $jobSecretReferences->payloadMetadata($job->secretReference),
                'secrets' => $secrets,
            ],
            message: 'Backup job secrets resolved for agent execution.',
        );
    }

    public function storeArtifact(
        StoreBackupArtifactRequest $request,
        string $jobPublicId,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        RegisterBackupArtifactAction $registerBackupArtifact,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $artifact = $registerBackupArtifact(
            $agent,
            $this->jobForAgent($agent, $jobPublicId),
            $request->validated(),
        );

        return ApiResponse::success(
            data: [
                'artifact' => new BackupArtifactResource($artifact),
            ],
            message: 'Backup artifact metadata stored.',
            status: 201,
        );
    }

    public function complete(
        CompleteBackupJobRequest $request,
        string $jobPublicId,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        CompleteBackupJobAction $completeBackupJob,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $job = $completeBackupJob(
            $agent,
            $this->jobForAgent($agent, $jobPublicId),
            $request->validated(),
        );

        return ApiResponse::success(
            data: [
                'job' => new BackupJobResource($job),
            ],
            message: 'Backup job completed.',
        );
    }

    public function fail(
        FailBackupJobRequest $request,
        string $jobPublicId,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        FailBackupJobAction $failBackupJob,
    ): JsonResponse {
        ['agent' => $agent, 'identity' => $identity] = $this->authenticate($request, $authenticateAgentIdentity);
        $recordAgentCheckIn($agent, $identity, []);

        $job = $failBackupJob(
            $agent,
            $this->jobForAgent($agent, $jobPublicId),
            $request->validated(),
        );

        return ApiResponse::success(
            data: [
                'job' => new BackupJobResource($job),
            ],
            message: 'Backup job failed.',
        );
    }

    /**
     * @return array{agent: Agent, identity: AgentIdentity}
     */
    private function authenticate(
        Request $request,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
    ): array {
        return $authenticateAgentIdentity(
            agentPublicId: $request->header('X-Agent-Id'),
            credentialId: $request->header('X-Agent-Credential-Id'),
            credentialSecret: $request->bearerToken(),
            ipAddress: $request->ip(),
        );
    }

    private function jobForAgent(Agent $agent, string $jobPublicId): BackupJob
    {
        return $agent->backupJobs()
            ->with(['policy', 'agent', 'attempts', 'artifacts', 'restoreJob', 'secretReference'])
            ->where('public_id', $jobPublicId)
            ->firstOrFail();
    }
}

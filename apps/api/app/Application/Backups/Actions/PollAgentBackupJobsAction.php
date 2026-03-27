<?php

namespace App\Application\Backups\Actions;

use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class PollAgentBackupJobsAction
{
    public function __construct(
        private readonly ManagedStorageBackupEligibilityService $managedStorageBackups,
        private readonly RejectBackupJobDispatchAction $rejectBackupJobDispatch,
    ) {}

    /**
     * @return Collection<int, BackupJob>
     */
    public function __invoke(Agent $agent, int $limit): Collection
    {
        $staleThreshold = now()->subSeconds((int) config('backups.dispatch_stale_after_seconds', 120));

        return DB::transaction(function () use ($agent, $limit, $staleThreshold): Collection {
            $jobs = BackupJob::query()
                ->with(['policy', 'agent'])
                ->where('agent_id', $agent->getKey())
                ->where(function ($query) use ($staleThreshold) {
                    $query->where('status', BackupJobStatus::Pending)
                        ->orWhere(function ($dispatched) use ($staleThreshold) {
                            $dispatched
                                ->where('status', BackupJobStatus::Dispatched)
                                ->where(function ($stale) use ($staleThreshold) {
                                    $stale->whereNull('dispatched_at')
                                        ->orWhere('dispatched_at', '<=', $staleThreshold);
                                });
                        });
                })
                ->orderBy('created_at')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            $dispatchableJobs = collect();

            foreach ($jobs as $job) {
                try {
                    $this->managedStorageBackups->ensureJobDispatchable($job);
                } catch (Throwable $throwable) {
                    ($this->rejectBackupJobDispatch)(
                        job: $job,
                        throwable: $throwable,
                        reason: 'dispatch_preflight_failed',
                    );

                    continue;
                }

                $job->forceFill([
                    'status' => BackupJobStatus::Dispatched,
                    'dispatched_at' => now(),
                    'last_heartbeat_at' => now(),
                ])->save();

                $dispatchableJobs->push($job);
            }

            return $dispatchableJobs->map(fn (BackupJob $job) => $job->fresh()->load(['policy', 'agent']));
        });
    }
}

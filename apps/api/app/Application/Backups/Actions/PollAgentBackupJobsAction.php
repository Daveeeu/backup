<?php

namespace App\Application\Backups\Actions;

use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PollAgentBackupJobsAction
{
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

            foreach ($jobs as $job) {
                $job->forceFill([
                    'status' => BackupJobStatus::Dispatched,
                    'dispatched_at' => now(),
                    'last_heartbeat_at' => now(),
                ])->save();
            }

            return $jobs->map(fn (BackupJob $job) => $job->fresh()->load(['policy', 'agent']));
        });
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Models\BackupJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BackupJob $job */
        $job = $this->resource;

        return [
            'id' => $job->public_id,
            'status' => $job->status->value,
            'job_type' => $job->job_type->value,
            'progress_percentage' => $job->progress_percentage,
            'managed_storage_reserved_bytes' => $job->managed_storage_reserved_bytes,
            'managed_storage_reservation_source' => $job->managed_storage_reservation_source,
            'status_message' => $job->status_message,
            'error_message' => $job->error_message,
            'result' => $job->result ?? new \stdClass,
            'policy' => $this->whenLoaded('policy', fn () => $job->policy === null ? null : [
                'id' => $job->policy->getKey(),
                'name' => $job->policy->name,
                'backup_type' => $job->policy->backup_type->value,
            ]),
            'agent' => $this->whenLoaded('agent', fn () => [
                'id' => $job->agent->public_id,
                'name' => $job->agent->name,
                'status' => $job->agent->effectiveStatus()->value,
            ]),
            'attempts' => $this->whenLoaded('attempts', fn () => $job->attempts->map(fn ($attempt) => [
                'id' => $attempt->getKey(),
                'attempt_number' => $attempt->attempt_number,
                'status' => $attempt->status->value,
                'progress_percentage' => $attempt->progress_percentage,
                'status_message' => $attempt->status_message,
                'started_at' => $attempt->started_at?->toIso8601String(),
                'completed_at' => $attempt->completed_at?->toIso8601String(),
                'failed_at' => $attempt->failed_at?->toIso8601String(),
            ])),
            'artifacts' => $this->whenLoaded('artifacts', fn () => BackupArtifactResource::collection($job->artifacts)),
            'queued_at' => $job->queued_at?->toIso8601String(),
            'dispatched_at' => $job->dispatched_at?->toIso8601String(),
            'started_at' => $job->started_at?->toIso8601String(),
            'last_heartbeat_at' => $job->last_heartbeat_at?->toIso8601String(),
            'managed_storage_reserved_at' => $job->managed_storage_reserved_at?->toIso8601String(),
            'managed_storage_reservation_released_at' => $job->managed_storage_reservation_released_at?->toIso8601String(),
            'completed_at' => $job->completed_at?->toIso8601String(),
            'failed_at' => $job->failed_at?->toIso8601String(),
            'cancelled_at' => $job->cancelled_at?->toIso8601String(),
            'created_at' => $job->created_at?->toIso8601String(),
            'updated_at' => $job->updated_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Models\RestoreJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestoreJobResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var RestoreJob $restoreJob */
        $restoreJob = $this->resource;

        return [
            'id' => $restoreJob->public_id,
            'status' => $restoreJob->status->value,
            'progress_percentage' => $restoreJob->progress_percentage,
            'target_mode' => $restoreJob->target_mode,
            'overwrite_existing' => $restoreJob->overwrite_existing,
            'request_note' => $restoreJob->request_note,
            'approval_note' => $restoreJob->approval_note,
            'rejection_reason' => $restoreJob->rejection_reason,
            'status_message' => $restoreJob->status_message,
            'error_message' => $restoreJob->error_message,
            'result' => $restoreJob->result ?? new \stdClass(),
            'log_excerpt' => $restoreJob->log_excerpt,
            'backup_artifact' => $this->whenLoaded(
                'artifact',
                fn () => new BackupArtifactResource($restoreJob->artifact)
            ),
            'restore_target' => $this->whenLoaded('target', fn () => [
                'id' => $restoreJob->target->public_id,
                'name' => $restoreJob->target->name,
                'driver' => $restoreJob->target->driver->value,
                'host' => $restoreJob->target->host,
                'port' => $restoreJob->target->port,
                'maintenance_database' => $restoreJob->target->maintenance_database,
                'database' => $restoreJob->target->database,
                'username' => $restoreJob->target->username,
                'ssl_mode' => $restoreJob->target->ssl_mode,
                'overwrite_existing' => $restoreJob->target->overwrite_existing,
                'metadata' => $restoreJob->target->metadata ?? new \stdClass(),
            ]),
            'agent' => $this->whenLoaded('agent', fn () => [
                'id' => $restoreJob->agent->public_id,
                'internal_id' => $restoreJob->agent->getKey(),
                'name' => $restoreJob->agent->name,
                'status' => $restoreJob->agent->effectiveStatus()->value,
            ]),
            'requested_by' => $this->whenLoaded('requestedBy', fn () => $restoreJob->requestedBy === null ? null : [
                'id' => $restoreJob->requestedBy->getKey(),
                'name' => $restoreJob->requestedBy->name,
                'email' => $restoreJob->requestedBy->email,
            ]),
            'approved_by' => $this->whenLoaded('approvedBy', fn () => $restoreJob->approvedBy === null ? null : [
                'id' => $restoreJob->approvedBy->getKey(),
                'name' => $restoreJob->approvedBy->name,
                'email' => $restoreJob->approvedBy->email,
            ]),
            'rejected_by' => $this->whenLoaded('rejectedBy', fn () => $restoreJob->rejectedBy === null ? null : [
                'id' => $restoreJob->rejectedBy->getKey(),
                'name' => $restoreJob->rejectedBy->name,
                'email' => $restoreJob->rejectedBy->email,
            ]),
            'execution_job' => $this->whenLoaded('executionJob', fn () => $restoreJob->executionJob === null ? null : [
                'id' => $restoreJob->executionJob->public_id,
                'status' => $restoreJob->executionJob->status->value,
                'job_type' => $restoreJob->executionJob->job_type->value,
                'progress_percentage' => $restoreJob->executionJob->progress_percentage,
                'status_message' => $restoreJob->executionJob->status_message,
                'error_message' => $restoreJob->executionJob->error_message,
            ]),
            'requested_at' => $restoreJob->requested_at?->toIso8601String(),
            'approved_at' => $restoreJob->approved_at?->toIso8601String(),
            'rejected_at' => $restoreJob->rejected_at?->toIso8601String(),
            'started_at' => $restoreJob->started_at?->toIso8601String(),
            'completed_at' => $restoreJob->completed_at?->toIso8601String(),
            'failed_at' => $restoreJob->failed_at?->toIso8601String(),
            'created_at' => $restoreJob->created_at?->toIso8601String(),
            'updated_at' => $restoreJob->updated_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Models\BackupJob;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgentBackupJobResource extends JsonResource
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
            'job_type' => $job->job_type->value,
            'status' => $job->status->value,
            'payload' => $job->payload ?? new \stdClass(),
            'queued_at' => $job->queued_at?->toIso8601String(),
            'dispatched_at' => $job->dispatched_at?->toIso8601String(),
            'policy' => $job->policy === null ? null : [
                'id' => $job->policy->getKey(),
                'name' => $job->policy->name,
                'backup_type' => $job->policy->backup_type->value,
                'schedule_type' => $job->policy->schedule_type->value,
            ],
        ];
    }
}

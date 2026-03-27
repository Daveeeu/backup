<?php

namespace App\Http\Resources\Api\V1;

use App\Models\BackupArtifact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupArtifactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BackupArtifact $artifact */
        $artifact = $this->resource;

        return [
            'id' => $artifact->public_id,
            'name' => $artifact->name,
            'storage_source' => $artifact->storage_source,
            'storage_mode' => $artifact->storage_mode?->value,
            'is_platform_managed' => $artifact->isPlatformManaged(),
            'storage_provider' => $artifact->storage_provider,
            'storage_bucket' => $artifact->storage_bucket,
            'storage_region' => $artifact->storage_region,
            'storage_endpoint' => $artifact->storage_endpoint,
            'storage_path' => $artifact->storage_path,
            'size_bytes' => $artifact->size_bytes,
            'checksum_sha256' => $artifact->checksum_sha256,
            'compression_algorithm' => $artifact->compression_algorithm,
            'encryption_algorithm' => $artifact->encryption_algorithm,
            'encryption_version' => $artifact->encryption_version,
            'retention_days' => $artifact->retention_days,
            'purge_status' => $artifact->purge_status?->value,
            'purge_attempts' => $artifact->purge_attempts,
            'purge_last_error' => $artifact->purge_last_error,
            'deletion_reason' => $artifact->deletion_reason,
            'is_expired' => $artifact->isExpired(),
            'metadata' => $artifact->metadata ?? new \stdClass,
            'job' => $this->whenLoaded('job', fn () => [
                'id' => $artifact->job->public_id,
                'status' => $artifact->job->status->value,
                'job_type' => $artifact->job->job_type->value,
            ]),
            'policy' => $this->whenLoaded('policy', fn () => $artifact->policy === null ? null : [
                'id' => $artifact->policy->getKey(),
                'name' => $artifact->policy->name,
            ]),
            'agent' => $this->whenLoaded('agent', fn () => [
                'id' => $artifact->agent->public_id,
                'name' => $artifact->agent->name,
            ]),
            'uploaded_at' => $artifact->uploaded_at?->toIso8601String(),
            'retention_expires_at' => $artifact->retention_expires_at?->toIso8601String(),
            'purge_scheduled_at' => $artifact->purge_scheduled_at?->toIso8601String(),
            'purge_requested_at' => $artifact->purge_requested_at?->toIso8601String(),
            'purged_at' => $artifact->purged_at?->toIso8601String(),
            'deleted_at' => $artifact->deleted_at?->toIso8601String(),
            'created_at' => $artifact->created_at?->toIso8601String(),
            'updated_at' => $artifact->updated_at?->toIso8601String(),
        ];
    }
}

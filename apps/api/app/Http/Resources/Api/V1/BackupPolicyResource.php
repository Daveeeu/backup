<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Models\BackupPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BackupPolicyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BackupPolicy $policy */
        $policy = $this->resource;

        return [
            'id' => $policy->getKey(),
            'name' => $policy->name,
            'backup_type' => $policy->backup_type->value,
            'schedule_type' => $policy->schedule_type->value,
            'cron_expression' => $policy->cron_expression,
            'retention_days' => $policy->retention_days,
            'storage_mode' => $policy->relationLoaded('storageTarget') && $policy->storageTarget !== null
                ? StorageMode::fromStorageTargetSource($policy->storageTarget->source)->value
                : null,
            'compression_enabled' => $policy->compression_enabled,
            'encryption_enabled' => $policy->encryption_enabled,
            'is_active' => $policy->is_active,
            'last_dispatched_at' => $policy->last_dispatched_at?->toIso8601String(),
            'agent' => $this->whenLoaded('agent', fn () => [
                'id' => $policy->agent->getKey(),
                'public_id' => $policy->agent->public_id,
                'name' => $policy->agent->name,
                'status' => $policy->agent->effectiveStatus()->value,
            ]),
            'database_connection' => $this->whenLoaded('databaseConnection', fn () => [
                'id' => $policy->databaseConnection->getKey(),
                'name' => $policy->databaseConnection->name,
                'driver' => $policy->databaseConnection->driver->value,
                'host' => $policy->databaseConnection->host,
                'database' => $policy->databaseConnection->database,
            ]),
            'storage_target' => $this->whenLoaded('storageTarget', fn () => [
                'id' => $policy->storageTarget->getKey(),
                'name' => $policy->storageTarget->name,
                'source' => $policy->storageTarget->source->value,
                'is_platform_managed' => $policy->storageTarget->isPlatformManaged(),
                'provider' => $policy->storageTarget->provider->value,
                'bucket' => $policy->storageTarget->bucket,
                'prefix' => $policy->storageTarget->prefix,
            ]),
            'created_at' => $policy->created_at?->toIso8601String(),
            'updated_at' => $policy->updated_at?->toIso8601String(),
        ];
    }
}

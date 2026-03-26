<?php

namespace App\Application\StorageTargets\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Subscriptions\Services\WorkspaceLimitEnforcer;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpsertStorageTargetAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceLimitEnforcer $workspaceLimitEnforcer,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(
        User $actor,
        Workspace $workspace,
        array $attributes,
        Request $request,
        ?StorageTarget $storageTarget = null,
    ): StorageTarget {
        $storageTarget ??= new StorageTarget([
            'workspace_id' => $workspace->getKey(),
        ]);

        return DB::transaction(function () use ($actor, $workspace, $attributes, $request, $storageTarget): StorageTarget {
            $isCreating = ! $storageTarget->exists;
            $isDefault = (bool) ($attributes['is_default'] ?? false);

            if ($isCreating) {
                $this->workspaceLimitEnforcer->ensureStorageTargetSlotAvailable($workspace);
            }

            if ($isCreating && ! $workspace->storageTargets()->where('source', StorageTargetSource::UserProvided->value)->exists()) {
                $isDefault = true;
            }

            $storageTarget->fill([
                'workspace_id' => $workspace->getKey(),
                'name' => trim((string) $attributes['name']),
                'source' => StorageTargetSource::UserProvided,
                'provider' => $attributes['provider'],
                'bucket' => trim((string) $attributes['bucket']),
                'region' => trim((string) $attributes['region']),
                'endpoint' => $this->nullableTrim($attributes['endpoint'] ?? null),
                'prefix' => $this->nullableTrim($attributes['prefix'] ?? null),
                'is_default' => $isDefault,
            ]);

            if ($isCreating || $this->hasNonEmptyString($attributes, 'access_key')) {
                $storageTarget->access_key = trim((string) $attributes['access_key']);
            }

            if ($isCreating || $this->hasNonEmptyString($attributes, 'secret_key')) {
                $storageTarget->secret_key = trim((string) $attributes['secret_key']);
            }

            $storageTarget->save();

            if ($isDefault) {
                $workspace->storageTargets()
                    ->whereKeyNot($storageTarget->getKey())
                    ->update(['is_default' => false]);
            }

            $storageTarget = $storageTarget->fresh();

            $this->auditLogService->record(
                event: $isCreating ? 'storage_target.created' : 'storage_target.updated',
                actor: $actor,
                workspace: $workspace,
                auditable: $storageTarget,
                metadata: [
                    'storage_target_id' => $storageTarget->getKey(),
                    'source' => $storageTarget->source->value,
                    'provider' => $storageTarget->provider->value,
                    'bucket' => $storageTarget->bucket,
                    'is_default' => $storageTarget->is_default,
                ],
                request: $request,
            );

            return $storageTarget;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function hasNonEmptyString(array $attributes, string $key): bool
    {
        return array_key_exists($key, $attributes)
            && is_string($attributes[$key])
            && trim($attributes[$key]) !== '';
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}

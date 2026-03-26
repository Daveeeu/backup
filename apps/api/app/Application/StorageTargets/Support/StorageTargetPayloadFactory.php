<?php

namespace App\Application\StorageTargets\Support;

use App\Application\Subscriptions\Exceptions\WorkspaceFeatureUnavailableException;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Models\StorageTarget;
use Symfony\Component\HttpFoundation\Response;

class StorageTargetPayloadFactory
{
    public function __construct(
        private readonly PlatformManagedStorageService $platformManagedStorage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forStorageTarget(StorageTarget $storageTarget): array
    {
        if ($storageTarget->isPlatformManaged()) {
            if (! $this->platformManagedStorage->isConfigured()) {
                throw new WorkspaceFeatureUnavailableException(
                    feature: PlanFeatureKey::ManagedStorageEnabled,
                    planCode: 'platform',
                    reason: 'service_not_configured',
                    upgradeRequired: false,
                    status: Response::HTTP_SERVICE_UNAVAILABLE,
                );
            }

            return $this->platformManagedStorage->runtimePayload($storageTarget);
        }

        return [
            'id' => $storageTarget->getKey(),
            'name' => $storageTarget->name,
            'source' => $storageTarget->source->value,
            'provider' => $storageTarget->provider->value,
            'bucket' => $storageTarget->bucket,
            'region' => $storageTarget->region,
            'endpoint' => $storageTarget->endpoint,
            'access_key' => $storageTarget->access_key,
            'secret_key' => $storageTarget->secret_key,
            'prefix' => $storageTarget->prefix,
        ];
    }
}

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

            return collect($this->platformManagedStorage->runtimePayload($storageTarget))
                ->except(['access_key', 'secret_key'])
                ->all();
        }

        return [
            'id' => $storageTarget->getKey(),
            'name' => $storageTarget->name,
            'source' => $storageTarget->source->value,
            'provider' => $storageTarget->provider->value,
            'bucket' => $storageTarget->bucket,
            'region' => $storageTarget->region,
            'endpoint' => $storageTarget->endpoint,
            'prefix' => $storageTarget->prefix,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function secretPayloadForStorageTarget(StorageTarget $storageTarget): array
    {
        if ($storageTarget->isPlatformManaged()) {
            return collect($this->platformManagedStorage->runtimePayload($storageTarget))
                ->only(['access_key', 'secret_key'])
                ->filter(fn (?string $value): bool => is_string($value) && trim($value) !== '')
                ->all();
        }

        return array_filter([
            'access_key' => $storageTarget->access_key,
            'secret_key' => $storageTarget->secret_key,
        ], static fn (?string $value): bool => is_string($value) && trim($value) !== '');
    }
}

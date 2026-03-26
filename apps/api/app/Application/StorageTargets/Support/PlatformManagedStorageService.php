<?php

namespace App\Application\StorageTargets\Support;

use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\BackupArtifact;
use App\Models\StorageTarget;
use App\Models\Workspace;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class PlatformManagedStorageService
{
    public function isConfigured(): bool
    {
        return $this->bucket() !== null
            && $this->accessKey() !== null
            && $this->secretKey() !== null;
    }

    public function provider(): StorageTargetProvider
    {
        return StorageTargetProvider::tryFrom((string) config('managed-storage.provider', StorageTargetProvider::S3->value))
            ?? StorageTargetProvider::S3;
    }

    public function bucket(): ?string
    {
        $bucket = trim((string) config('managed-storage.bucket', ''));

        return $bucket !== '' ? $bucket : null;
    }

    public function region(): string
    {
        return trim((string) config('managed-storage.region', 'us-east-1')) ?: 'us-east-1';
    }

    public function endpoint(): ?string
    {
        $endpoint = trim((string) config('managed-storage.endpoint', ''));

        return $endpoint !== '' ? $endpoint : null;
    }

    public function prefixRoot(): ?string
    {
        $prefix = trim((string) config('managed-storage.prefix', ''));

        return $prefix !== '' ? trim($prefix, '/') : null;
    }

    public function termsVersion(): string
    {
        return trim((string) config('managed-storage.terms.version', '2026-03-managed-storage-v1')) ?: '2026-03-managed-storage-v1';
    }

    public function termsDocumentUri(): ?string
    {
        $uri = trim((string) config('managed-storage.terms.document_uri', ''));

        return $uri !== '' ? $uri : null;
    }

    public function ensureWorkspaceStorageTarget(Workspace $workspace): StorageTarget
    {
        return StorageTarget::query()->updateOrCreate(
            [
                'workspace_id' => $workspace->getKey(),
                'source' => StorageTargetSource::PlatformManaged->value,
            ],
            [
                'name' => 'Platform-managed storage',
                'source' => StorageTargetSource::PlatformManaged,
                'provider' => $this->provider(),
                'bucket' => $this->bucket(),
                'region' => $this->region(),
                'endpoint' => $this->endpoint(),
                'access_key' => '',
                'secret_key' => '',
                'prefix' => $this->workspacePrefix($workspace),
                'is_default' => ! $workspace->storageTargets()->where('source', StorageTargetSource::UserProvided->value)->exists(),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function runtimePayload(StorageTarget $storageTarget): array
    {
        return [
            'id' => $storageTarget->getKey(),
            'name' => $storageTarget->name,
            'source' => $storageTarget->source->value,
            'provider' => $this->provider()->value,
            'bucket' => $this->bucket(),
            'region' => $this->region(),
            'endpoint' => $this->endpoint(),
            'access_key' => $this->accessKey(),
            'secret_key' => $this->secretKey(),
            'prefix' => $storageTarget->prefix,
        ];
    }

    public function deleteArtifactObject(BackupArtifact $artifact): void
    {
        $this->deleteObject((string) $artifact->storage_path);
    }

    public function deleteObject(string $path): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $this->disk()->delete(trim($path));
    }

    private function disk(): Filesystem
    {
        return Storage::build([
            'driver' => 's3',
            'key' => $this->accessKey(),
            'secret' => $this->secretKey(),
            'region' => $this->region(),
            'bucket' => $this->bucket(),
            'endpoint' => $this->endpoint(),
            'use_path_style_endpoint' => (bool) config('managed-storage.use_path_style_endpoint', false),
            'throw' => false,
        ]);
    }

    private function workspacePrefix(Workspace $workspace): string
    {
        $segments = array_filter([
            $this->prefixRoot(),
            'workspaces',
            (string) $workspace->getKey(),
        ]);

        return implode('/', $segments);
    }

    private function accessKey(): ?string
    {
        $key = trim((string) config('managed-storage.access_key_id', ''));

        return $key !== '' ? $key : null;
    }

    private function secretKey(): ?string
    {
        $secret = trim((string) config('managed-storage.secret_access_key', ''));

        return $secret !== '' ? $secret : null;
    }
}

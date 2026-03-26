<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StorageTargetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->name,
            'source' => $this->source?->value ?? $this->source,
            'is_platform_managed' => $this->isPlatformManaged(),
            'is_mutable' => $this->isUserProvided(),
            'provider' => $this->provider?->value ?? $this->provider,
            'bucket' => $this->bucket,
            'region' => $this->region,
            'endpoint' => $this->endpoint,
            'prefix' => $this->prefix,
            'is_default' => (bool) $this->is_default,
            'has_access_key' => is_string($this->access_key) && trim($this->access_key) !== '',
            'has_secret_key' => is_string($this->secret_key) && trim($this->secret_key) !== '',
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

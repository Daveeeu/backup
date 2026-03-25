<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Agent $agent */
        $agent = $this->resource;

        return [
            'id' => $agent->public_id,
            'internal_id' => $agent->getKey(),
            'name' => $agent->name,
            'status' => $agent->effectiveStatus()->value,
            'fingerprint' => $agent->fingerprint,
            'hostname' => $agent->hostname,
            'platform' => $agent->platform,
            'version' => $agent->version,
            'labels' => $agent->labels ?? new \stdClass(),
            'workspace' => $this->whenLoaded('workspace', fn () => [
                'id' => $agent->workspace->getKey(),
                'name' => $agent->workspace->name,
                'slug' => $agent->workspace->slug,
            ]),
            'identity' => $this->whenLoaded('latestIdentity', fn () => $agent->latestIdentity === null ? null : [
                'id' => $agent->latestIdentity->public_id,
                'key_algorithm' => $agent->latestIdentity->key_algorithm,
                'fingerprint' => $agent->latestIdentity->fingerprint,
                'last_used_at' => $agent->latestIdentity->last_used_at?->toIso8601String(),
            ]),
            'registered_at' => $agent->registered_at?->toIso8601String(),
            'last_seen_at' => $agent->last_seen_at?->toIso8601String(),
            'revoked_at' => $agent->revoked_at?->toIso8601String(),
            'created_at' => $agent->created_at?->toIso8601String(),
            'updated_at' => $agent->updated_at?->toIso8601String(),
        ];
    }
}

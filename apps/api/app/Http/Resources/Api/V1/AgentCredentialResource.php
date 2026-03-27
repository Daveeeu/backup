<?php

namespace App\Http\Resources\Api\V1;

use App\Models\AgentIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgentCredentialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AgentIdentity $identity */
        $identity = $this->resource;
        $metadata = is_array($identity->metadata) ? $identity->metadata : [];

        return [
            'id' => $identity->public_id,
            'status' => $identity->status()->value,
            'is_currently_usable' => $identity->isActive(),
            'key_algorithm' => $identity->key_algorithm,
            'fingerprint' => $identity->fingerprint,
            'issued_via' => is_string($metadata['issued_via'] ?? null)
                ? $metadata['issued_via']
                : 'unknown',
            'rotated_from_credential_id' => $identity->rotatedFrom?->public_id,
            'replacement_credential_id' => $identity->rotatedTo?->public_id,
            'issued_at' => $identity->issued_at?->toIso8601String(),
            'last_used_at' => $identity->last_used_at?->toIso8601String(),
            'expires_at' => $identity->expires_at?->toIso8601String(),
            'revoked_at' => $identity->revoked_at?->toIso8601String(),
            'revocation_reason' => $identity->revocation_reason,
            'created_at' => $identity->created_at?->toIso8601String(),
            'updated_at' => $identity->updated_at?->toIso8601String(),
        ];
    }
}

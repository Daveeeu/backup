<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Auth\Enums\MachineTokenAbility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkspaceApiTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $abilities = array_values(array_filter(
            is_array($this->abilities) ? $this->abilities : [],
            static fn (mixed $ability): bool => is_string($ability) && trim($ability) !== '',
        ));

        return [
            'id' => $this->public_id ?: (string) $this->getKey(),
            'name' => $this->name,
            'abilities' => $abilities,
            'scope_labels' => array_values(array_map(
                static fn (string $ability): string => MachineTokenAbility::tryFrom($ability)?->label() ?? $ability,
                $abilities,
            )),
            'scope_descriptions' => array_values(array_filter(array_map(
                static fn (string $ability): ?string => MachineTokenAbility::tryFrom($ability)?->description(),
                $abilities,
            ))),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'is_expired' => method_exists($this->resource, 'isExpired') ? $this->resource->isExpired() : false,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

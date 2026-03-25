<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkspaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subscription = $this->whenLoaded('currentSubscription');

        return [
            'id' => $this->getKey(),
            'name' => $this->name,
            'slug' => $this->slug,
            'settings' => $this->settings ?? new \stdClass,
            'subscription' => $this->when(
                $this->relationLoaded('currentSubscription') && $this->currentSubscription !== null,
                fn () => [
                    'status' => $this->currentSubscription->status->value,
                    'seats' => $this->currentSubscription->seats,
                    'current_period_start' => $this->currentSubscription->current_period_start?->toIso8601String(),
                    'current_period_end' => $this->currentSubscription->current_period_end?->toIso8601String(),
                    'plan' => $this->currentSubscription->plan === null ? null : [
                        'code' => $this->currentSubscription->plan->code,
                        'name' => $this->currentSubscription->plan->name,
                        'description' => $this->currentSubscription->plan->description,
                        'limits' => $this->currentSubscription->plan->limits,
                    ],
                ],
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthenticatedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $workspaceFromContext = $request->attributes->get(CurrentWorkspaceContext::WORKSPACE_ATTRIBUTE);
        $currentWorkspace = $workspaceFromContext ?? $this->currentWorkspace;
        $memberships = $this->relationLoaded('accessibleMemberships')
            ? $this->accessibleMemberships
            : $this->memberships;
        $currentWorkspaceRole = $currentWorkspace !== null
            ? $memberships->firstWhere('workspace_id', $currentWorkspace->getKey())?->role?->value
            : null;

        return [
            'user' => new UserResource($this->resource),
            'current_workspace' => $currentWorkspace !== null
                ? new WorkspaceContextResource([
                    'workspace' => $currentWorkspace,
                    'role' => $currentWorkspaceRole,
                ])
                : null,
            'memberships' => WorkspaceMemberResource::collection($memberships),
        ];
    }
}
